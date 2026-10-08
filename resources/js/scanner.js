/**
 * Read one QR code from the rear camera.
 *
 * The native BarcodeDetector (Chrome on Android — what most drivers carry) is
 * used when present. Safari has no BarcodeDetector, so iPhones fall back to
 * jsQR, which is loaded only then; nobody else downloads it.
 *
 * getUserMedia needs a secure context: HTTPS in production, or localhost.
 *
 * @param {HTMLVideoElement} video  Element to preview the camera in.
 * @returns {{ result: Promise<string>, stop: () => void }}
 */
export function scanOnce(video) {
    let stream = null;
    let stopped = false;

    const stop = () => {
        stopped = true;
        stream?.getTracks().forEach((track) => track.stop());
        video.srcObject = null;
    };

    const result = (async () => {
        stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: 'environment' },
            audio: false,
        });
        video.srcObject = stream;
        video.setAttribute('playsinline', '');
        await video.play();

        const decode = await decoder(video);

        while (!stopped) {
            const text = await decode();

            if (text) {
                stop();

                return text;
            }

            await new Promise((resolve) => setTimeout(resolve, 150));
        }

        throw new Error('cancelled');
    })();

    result.catch(stop);

    return { result, stop };
}

async function decoder(video) {
    if ('BarcodeDetector' in window) {
        const detector = new window.BarcodeDetector({ formats: ['qr_code'] });

        return async () => {
            const codes = await detector.detect(video).catch(() => []);

            return codes[0]?.rawValue ?? null;
        };
    }

    const { default: jsQR } = await import('jsqr');
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', { willReadFrequently: true });

    return async () => {
        if (!video.videoWidth) {
            return null;
        }

        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        context.drawImage(video, 0, 0);
        const image = context.getImageData(0, 0, canvas.width, canvas.height);

        return jsQR(image.data, image.width, image.height)?.data ?? null;
    };
}
