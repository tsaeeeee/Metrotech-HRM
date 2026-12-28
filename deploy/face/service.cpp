// Private, stateless 1:1 pilot. Never open a filesystem path supplied by a client.
#include <httplib.h>
#include <opencv2/imgcodecs.hpp>
#include <opencv2/imgproc.hpp>
#include <opencv2/objdetect.hpp>
#include <cmath>
#include <iostream>
#include <sstream>
#include <stdexcept>

using namespace cv;
static void require(bool ok) {
    if (!ok) throw std::invalid_argument("capture");
}

// The browser preview is mirrored, the JPEG is not. YuNet's first eye
// is image-left. Verify each requested roll independently of the UI.
static bool matches(char pose, double angle) {
    if (pose == 'C') return std::abs(angle) < 10;
    return std::abs(angle) >= 12 && std::abs(angle) <= 42 &&
        ((pose == 'L' && angle > 0) || (pose == 'R' && angle < 0));
}

struct Pipeline {
    Ptr<FaceDetectorYN> detector = FaceDetectorYN::create("detector.onnx", "", Size(320,320), .85f);
    Ptr<FaceRecognizerSF> recognizer = FaceRecognizerSF::create("recognizer.onnx", "");

    Mat extract(const std::string& bytes, char pose) {
        require(bytes.size() > 100 && bytes.size() <= 300000);
        Mat image = imdecode(Mat(1, int(bytes.size()), CV_8UC1, (void*)bytes.data()),
                             IMREAD_COLOR | IMREAD_IGNORE_ORIENTATION);
        require(image.cols >= 200 && image.rows >= 200 && image.cols <= 960 && image.rows <= 960);
        detector->setInputSize(image.size());
        Mat faces;
        detector->detect(image, faces);
        require(faces.rows == 1);
        const float* f = faces.ptr<float>();
        require(f[2] >= 95 && f[3] >= 95 && f[0] >= 0 && f[1] >= 0 &&
                f[0]+f[2] <= image.cols && f[1]+f[3] <= image.rows && f[6]-f[4] >= 28);
        const double angle = std::atan2(f[7]-f[5], f[6]-f[4])*180/CV_PI;
        require(matches(pose, angle));
        Mat aligned, gray, lap;
        recognizer->alignCrop(image, faces.row(0), aligned);
        cvtColor(aligned, gray, COLOR_BGR2GRAY);
        Laplacian(gray, lap, CV_64F);
        Scalar avg, sd;
        meanStdDev(lap, avg, sd);
        double light = mean(gray)[0];
        require(light > 40 && light < 220 && sd[0]*sd[0] > 28);
        if (light < 90) {
            Mat lab;
            cvtColor(aligned, lab, COLOR_BGR2Lab);
            std::vector<Mat> channels;
            split(lab, channels);
            createCLAHE(2, Size(6,6))->apply(channels[0], channels[0]);
            merge(channels, lab);
            cvtColor(lab, aligned, COLOR_Lab2BGR);
        }
        Mat embedding;
        recognizer->feature(aligned, embedding);
        require(embedding.total() == 128 && checkRange(embedding) && norm(embedding) > 0);
        Mat normalized;
        normalize(embedding, normalized);
        return normalized;
    }
};

int main(int argc, char**) {
    setNumThreads(1);
    Pipeline pipeline;
    if (argc > 1) {
        require(matches('C', 0) && matches('L', 19) && matches('R', -19) && !matches('R', 19) && !matches('L',0));
        Mat test(320, 320, CV_8UC3, Scalar::all(125)), faces, vector;
        pipeline.detector->detect(test, faces);
        require(faces.empty());
        pipeline.recognizer->feature(test(Rect(0,0,112,112)).clone(), vector);
        require(vector.total() == 128);
        std::cout << "Model loading, dimensions and pose checks passed\n";
        return 0;
    }
    httplib::Server api;
    api.new_task_queue = [] { return new httplib::ThreadPool(1); };
    api.set_payload_max_length(2400000);
    api.Get("/health", [](const auto&, auto& res) { res.set_content("ok","text/plain"); });
    api.Post("/verify", [&](const httplib::Request& req, httplib::Response& res) {
        res.set_header("Cache-Control","no-store");
        try {
            const auto poses = req.get_header_value("X-Poses");
            require(poses.size() == 7 && req.files.size() == poses.size());
            std::ostringstream json;
            json << "{\"model\":\"sface-2021dec-yunet-2023mar-v1\",\"vectors\":[";
            for (size_t i = 0; i < poses.size(); ++i) {
                const auto part = req.files.find("frame"+std::to_string(i));
                require(part != req.files.end());
                const auto& file = part->second;
                Mat vec = pipeline.extract(file.content, poses[i]);
                json << (i ? ",[" : "[");
                for (int j = 0; j < 128; ++j) json << (j ? "," : "") << vec.ptr<float>()[j];
                json << "]";
            }
            json << "]}";
            res.set_content(json.str(), "application/json");
        } catch (...) {
            res.status = 422;
            res.set_content("Invalid face sequence", "text/plain");
        }
    });
    return api.listen("0.0.0.0", 8090) ? 0 : 1;
}
