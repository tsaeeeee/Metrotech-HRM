FROM debian:trixie-slim AS build
RUN apt-get update && apt-get install -y --no-install-recommends \
    g++ pkg-config libopencv-objdetect-dev libopencv-imgcodecs-dev libopencv-dnn-dev \
    libcpp-httplib-dev curl ca-certificates
WORKDIR /face
COPY service.cpp .
RUN g++ -std=c++17 -O2 -Wall -I/usr/include/opencv4 service.cpp -o verify \
    -lopencv_dnn -lopencv_objdetect -lopencv_imgcodecs -lopencv_imgproc -lopencv_core $(pkg-config --cflags --libs cpp-httplib) -lssl -lcrypto -pthread
ARG ZOO=https://media.githubusercontent.com/media/opencv/opencv_zoo/48b10fa505aeb51fbd127fc60a5c660040e823b7/models
RUN curl -fsSL --retry 3 "$ZOO/face_detection_yunet/face_detection_yunet_2023mar.onnx" -o detector.onnx && \
    curl -fsSL --retry 3 "$ZOO/face_recognition_sface/face_recognition_sface_2021dec.onnx" -o recognizer.onnx && \
    echo '8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4  detector.onnx' | sha256sum -c - && \
    echo '0ba9fbfa01b5270c96627c4ef784da859931e02f04419c829e83484087c34e79  recognizer.onnx' | sha256sum -c -
RUN set -e; for model in face_detection_yunet face_recognition_sface; do curl -fsSL --retry 3 "https://raw.githubusercontent.com/opencv/opencv_zoo/48b10fa505aeb51fbd127fc60a5c660040e823b7/models/$model/LICENSE" -o "$model-LICENSE"; done
# Open Model Zoo anti-spoof-mn3, original ONNX weights (MIT).
RUN curl -fsSL --retry 3 https://storage.openvinotoolkit.org/repositories/open_model_zoo/public/2022.1/anti-spoof-mn3/anti-spoof-mn3.onnx -o anti-spoof-mn3.onnx && \
    echo '6de4534964b723397b3e8c995cadcf43bc007cc2f9930b95ae25f76adccece5d1d4d058d0b15117b9e4a9f758424f92a  anti-spoof-mn3.onnx' | sha384sum -c - && \
    curl -fsSL --retry 3 https://raw.githubusercontent.com/kprokofi/light-weight-face-anti-spoofing/master/LICENSE -o anti-spoof-mn3-LICENSE
RUN ./verify --test && mkdir -p /runtime && ldd ./verify | awk '/=> \// {print $3}' | sed 's|^/lib/|/usr/lib/|' | xargs -r cp -L --parents -t /runtime
FROM debian:trixie-slim
COPY --from=build /runtime/ /
WORKDIR /face
COPY --from=build /face/ ./
ENV OPENCV_IO_MAX_IMAGE_PIXELS=1048576 OPENCV_LOG_LEVEL=ERROR
USER 65534:65534
RUN ./verify --test
ENTRYPOINT ["./verify"]
