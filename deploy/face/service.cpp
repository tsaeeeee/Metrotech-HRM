// Private, stateless 1:1 pilot. Never open a filesystem path supplied by a client.
#include <httplib.h>
#include <opencv2/imgcodecs.hpp>
#include <opencv2/imgproc.hpp>
#include <opencv2/objdetect.hpp>
#include <opencv2/dnn.hpp>
#include <algorithm>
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
    if (pose == 'C' || pose == 'B') return std::abs(angle) < 10;
    return std::abs(angle) >= 12 && std::abs(angle) <= 42 &&
        ((pose == 'L' && angle > 0) || (pose == 'R' && angle < 0));
}

static bool validSequence(const std::string& poses) {
    if (poses.size() == 7)
        return poses == "CBCLLCC" || poses == "CBCRRCC" || poses == "CCLLCBC" || poses == "CCRRCBC";
    if (poses.size() != 9 || poses.substr(0,3) != "CBC") return false;
    for (size_t i=3; i<9; i+=2)
        if ((poses[i]!='L' && poses[i]!='R') || poses[i+1]!='C') return false;
    return true;
}

// Corroborate the client's open/closed/open sequence in aligned SFace coordinates.
// Both eye regions must change and recover more than ordinary inter-frame drift.
// A motion heuristic alone cannot establish liveness.
static bool eyeMotion(const Mat& start, const Mat& closed, const Mat& end) {
    for (int x : {38,74}) {
        Rect patch(x-11,45,22,14);
        auto delta = [&](const Mat& a, const Mat& b) {
            return norm(a(patch),b(patch),NORM_L1)/patch.area();
        };
        if (std::min(delta(start,closed), delta(closed,end)) <= std::max(5.,1.08*delta(start,end))) return false;
    }
    return true;
}

struct Pipeline {
    Ptr<FaceDetectorYN> detector = FaceDetectorYN::create("detector.onnx", "", Size(320,320), .85f);
    Ptr<FaceRecognizerSF> recognizer = FaceRecognizerSF::create("recognizer.onnx", "");

    dnn::Net screen = dnn::readNetFromONNX("anti-spoof-mn3.onnx");

    // Original ONNX RGB preprocessing from Open Model Zoo, class 0 = real.
    double realScore(const Mat& crop) {
        Mat rgb;
        resize(crop,rgb,Size(128,128));
        cvtColor(rgb,rgb,COLOR_BGR2RGB);
        rgb.convertTo(rgb,CV_32F);
        subtract(rgb,Scalar(151.2405,119.5950,107.8395),rgb);
        divide(rgb,Scalar(63.0105,56.4570,55.0035),rgb);
        screen.setInput(dnn::blobFromImage(rgb));
        Mat scores=screen.forward();
        require(scores.total()==2 && scores.type()==CV_32F && checkRange(scores,true,nullptr,0,1.00001)
                && std::abs(sum(scores)[0]-1.)<.001);
        return scores.ptr<float>()[0];
    }

    Mat extract(const std::string& bytes, char pose, Mat& gray, bool screenFrame) {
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
        if (screenFrame) {
            Rect crop{int(f[0]),int(f[1]),int(f[2]),int(f[3])};
            require(realScore(image(crop)) > .5);
        }
        Mat aligned, lap;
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
        require(validSequence("CBCLLCC") && validSequence("CCRRCBC") && validSequence("CBCLCRCLC")
            && !validSequence("CRCLCRC") && !validSequence("CCCCCCC"));
        Mat a(112,112,CV_8U,Scalar(130)), b=a.clone();
        require(!eyeMotion(a,a,a));
        b(Rect(27,45,22,14)).setTo(80);
        require(!eyeMotion(a,b,a));
        b(Rect(63,45,22,14)).setTo(80);
        require(eyeMotion(a,b,a) && !eyeMotion(a,b,b));
        pipeline.realScore(test);
        pipeline.detector->detect(test, faces);
        require(faces.empty());
        pipeline.recognizer->feature(test(Rect(0,0,112,112)).clone(), vector);
        require(vector.total() == 128);
        std::cout << "Model loading, dimensions and pose checks passed\n";
        return 0;
    }
    httplib::Server api;
    api.new_task_queue = [] { return new httplib::ThreadPool(1); };
    api.set_payload_max_length(2800000);
    api.Get("/health", [](const auto&, auto& res) { res.set_content("ok","text/plain"); });
    api.Post("/verify", [&](const httplib::Request& req, httplib::Response& res) {
        res.set_header("Cache-Control","no-store");
        try {
            const auto poses = req.get_header_value("X-Poses");
            require(validSequence(poses) && req.files.size() == poses.size());
            const size_t blink=poses.find('B');
            Mat eyes[3];
            std::ostringstream json;
            json << "{\"model\":\"sface-2021dec-yunet-2023mar-v1\",\"vectors\":[";
            for (size_t i = 0; i < poses.size(); ++i) {
                const auto part = req.files.find("frame"+std::to_string(i));
                require(part != req.files.end());
                const auto& file = part->second;
                Mat gray;
                Mat vec = pipeline.extract(file.content, poses[i], gray, i==blink-1 || i==blink+1);
                if (i>=blink-1 && i<=blink+1) eyes[i-(blink-1)]=gray;
                json << (i ? ",[" : "[");
                for (int j = 0; j < 128; ++j) json << (j ? "," : "") << vec.ptr<float>()[j];
                json << "]";
            }
            require(eyeMotion(eyes[0],eyes[1],eyes[2]));
            json << "],\"screened\":true}";
            res.set_content(json.str(), "application/json");
        } catch (...) {
            res.status = 422;
            res.set_content("Invalid face sequence", "text/plain");
        }
    });
    return api.listen("0.0.0.0", 8090) ? 0 : 1;
}
