// kontrol kamera hp: begitu jepret langsung mati, foto cuma dikompres di RAM lalu dibuang

let activeStream = null;
let torchOn = false;

export async function startCamera(videoEl) {
  stopCameraStream(videoEl);
  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    throw new Error('Browser tidak mendukung akses kamera. Pastikan halaman dibuka lewat HTTPS.');
  }

  activeStream = await navigator.mediaDevices.getUserMedia({
    audio: false,
    video: {
      facingMode: { ideal: 'environment' },
      width: { ideal: 1600 },
      height: { ideal: 1200 },
    },
  });

  videoEl.srcObject = activeStream;
  await videoEl.play();

  const track = activeStream.getVideoTracks()[0];
  const caps = typeof track?.getCapabilities === 'function' ? track.getCapabilities() : {};
  return { hasTorch: Boolean(caps && caps.torch) };
}

export async function toggleTorch() {
  if (!activeStream) return false;
  const track = activeStream.getVideoTracks()[0];
  if (!track || typeof track.applyConstraints !== 'function') return false;
  torchOn = !torchOn;
  try {
    await track.applyConstraints({ advanced: [{ torch: torchOn }] });
  } catch {
    torchOn = false;
  }
  return torchOn;
}

export function stopCameraStream(videoEl = null) {
  torchOn = false;
  if (activeStream) {
    activeStream.getTracks().forEach((t) => t.stop());
    activeStream = null;
  }
  if (videoEl) {
    videoEl.pause();
    videoEl.srcObject = null;
  }
}

// hitung area potong (sx, sy, sw, sh) biar hasil jepretan pas sesuai kotak pembatas kamera
export function computeGuideCrop(videoW, videoH, videoRect, guideRect) {
  if (!videoRect || !guideRect || videoRect.width <= 0 || videoRect.height <= 0 || guideRect.width <= 0 || guideRect.height <= 0) {
    return { sx: 0, sy: 0, sw: videoW, sh: videoH };
  }
  const scale = Math.max(videoRect.width / videoW, videoRect.height / videoH);
  const renderedW = videoW * scale;
  const renderedH = videoH * scale;
  const offsetX = videoRect.left - (renderedW - videoRect.width) / 2;
  const offsetY = videoRect.top - (renderedH - videoRect.height) / 2;

  const rawSx = (guideRect.left - offsetX) / scale;
  const rawSy = (guideRect.top - offsetY) / scale;
  const rawSw = guideRect.width / scale;
  const rawSh = guideRect.height / scale;

  const sx = Math.max(0, Math.min(videoW - 1, Math.round(rawSx)));
  const sy = Math.max(0, Math.min(videoH - 1, Math.round(rawSy)));
  const sw = Math.max(1, Math.min(videoW - sx, Math.round(rawSw)));
  const sh = Math.max(1, Math.min(videoH - sy, Math.round(rawSh)));
  return { sx, sy, sw, sh };
}

export function captureFrameAndStop(videoEl, guideEl = null, maxSide = 1400, quality = 0.80) {
  const vw = videoEl.videoWidth || 1280;
  const vh = videoEl.videoHeight || 960;
  const crop = guideEl
    ? computeGuideCrop(vw, vh, videoEl.getBoundingClientRect(), guideEl.getBoundingClientRect())
    : { sx: 0, sy: 0, sw: vw, sh: vh };

  const outScale = Math.min(1, maxSide / Math.max(crop.sw, crop.sh));
  const canvas = document.createElement('canvas');
  canvas.width = Math.max(1, Math.round(crop.sw * outScale));
  canvas.height = Math.max(1, Math.round(crop.sh * outScale));

  const ctx = canvas.getContext('2d');
  ctx.drawImage(videoEl, crop.sx, crop.sy, crop.sw, crop.sh, 0, 0, canvas.width, canvas.height);

  // langsung matiin kamera abis jepret biar hp gak panas & hemat baterai
  stopCameraStream(videoEl);

  const dataUrl = canvas.toDataURL('image/jpeg', quality);

  // langsung bersihin canvas biar gak makan RAM browser hp
  ctx.clearRect(0, 0, canvas.width, canvas.height);
  canvas.width = 0;
  canvas.height = 0;

  return dataUrl;
}
