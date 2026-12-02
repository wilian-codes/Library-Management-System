// Scanning with a camera at the desk (a phone or tablet). It reads with the browser's own BarcodeDetector,
// so no library is needed. Browsers without it, or a PC without a camera, get a message and use the USB scanner.
// A camera only works on https:// or on localhost.
const cameraBox = document.getElementById('camera');
const cameraVideo = document.getElementById('camera_video');
const cameraStatus = document.getElementById('camera_status');
let cameraStream = null;
let cameraTimer = 0;

function stopCamera() {
    window.clearInterval(cameraTimer);
    cameraStream?.getTracks().forEach((track) => track.stop());
    cameraStream = null;
    cameraVideo.srcObject = null;
}

/** Puts a read code into the right box and sends it, as if the USB scanner had typed it. */
function useCode(text) {
    const isMemberCard = text.toUpperCase().startsWith('LIBM:');
    const memberForm = document.getElementById('member_form');
    const bookInput = document.getElementById('scan_text');
    const form = isMemberCard && memberForm ? memberForm : document.getElementById('scan');
    const input = form === memberForm ? document.getElementById('member_text') : bookInput;

    if (input.disabled) {
        cameraStatus.textContent = 'Scan the member\'s card first.';
        return false;
    }
    input.value = text;
    form.requestSubmit();
    return true;
}

async function startCamera() {
    if (!('BarcodeDetector' in window) || !navigator.mediaDevices?.getUserMedia) {
        cameraStatus.textContent = 'This browser can\'t read codes with a camera. Use the USB scanner, or open the desk in Chrome on a phone or tablet.';
        return;
    }
    try {
        cameraStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
    } catch {
        cameraStatus.textContent = 'No camera was found, or it was not allowed. Use the USB scanner.';
        return;
    }

    cameraVideo.srcObject = cameraStream;
    await cameraVideo.play();
    const detector = new BarcodeDetector({ formats: ['qr_code', 'code_128'] });
    let lastText = '';
    cameraTimer = window.setInterval(async () => {
        const codes = await detector.detect(cameraVideo).catch(() => []);
        const text = codes[0]?.rawValue?.trim() ?? '';
        if (text === '' || text === lastText) {
            return;
        }
        lastText = text;   // the same code in view is read once
        if (useCode(text)) {
            cameraStatus.textContent = `Read ${text.startsWith('LIBM:') ? 'a member card' : text}. Hold up the next one.`;
        }
    }, 350);
}

document.getElementById('camera_button')?.addEventListener('click', () => { if (cameraStream === null) { startCamera(); } });
cameraBox?.addEventListener('close', stopCamera);
