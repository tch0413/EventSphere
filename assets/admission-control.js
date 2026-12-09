(function () {
  "use strict";

  var form = document.getElementById("admission-scan-form");
  if (!form) return;

  var video = document.getElementById("admission-camera");
  var canvas = document.getElementById("admission-frame");
  var input = document.getElementById("admission-qr");
  var imageInput = document.getElementById("admission-image");
  var startButton = document.getElementById("admission-camera-start");
  var stopButton = document.getElementById("admission-camera-stop");
  var status = document.getElementById("admission-camera-status");
  var stream = null;
  var frameRequest = 0;
  var scanning = false;
  var busy = false;
  var detector = null;
  var lastScanAt = 0;

  function setStatus(key) {
    status.textContent = status.dataset[key] || "";
  }

  function stopCamera() {
    scanning = false;
    busy = false;
    if (frameRequest) window.cancelAnimationFrame(frameRequest);
    frameRequest = 0;
    if (stream) {
      stream.getTracks().forEach(function (track) {
        track.stop();
      });
    }
    stream = null;
    if (video) {
      video.pause();
      video.srcObject = null;
      video.hidden = true;
    }
    if (startButton) startButton.disabled = false;
    if (stopButton) stopButton.disabled = true;
    setStatus("off");
  }

  function submitPayload(payload) {
    if (!payload) return;
    input.value = payload;
    stopCamera();
    if (typeof form.requestSubmit === "function") {
      form.requestSubmit();
    } else if (form.checkValidity()) {
      form.submit();
    }
  }

  function imageDataFrom(source) {
    var width = source.videoWidth || source.naturalWidth || source.width;
    var height = source.videoHeight || source.naturalHeight || source.height;
    if (!width || !height) return null;
    canvas.width = width;
    canvas.height = height;
    var context = canvas.getContext("2d", { willReadFrequently: true });
    context.drawImage(source, 0, 0, width, height);
    return context.getImageData(0, 0, width, height);
  }

  async function decodeImage(source) {
    var pixels = imageDataFrom(source);
    if (!pixels) return null;
    if (detector) {
      try {
        var codes = await detector.detect(canvas);
        if (codes && codes.length && codes[0].rawValue) return codes[0].rawValue;
      } catch (error) {
        // Fall through to the local decoder when the native detector cannot read this image.
      }
    }
    if (typeof window.jsQR === "function") {
      var decoded = window.jsQR(pixels.data, pixels.width, pixels.height, {
        inversionAttempts: "attemptBoth"
      });
      return decoded ? decoded.data : null;
    }
    return null;
  }

  async function createDetector() {
    if (typeof window.BarcodeDetector !== "function") return null;
    try {
      if (typeof window.BarcodeDetector.getSupportedFormats === "function") {
        var formats = await window.BarcodeDetector.getSupportedFormats();
        if (formats.indexOf("qr_code") === -1) return null;
      }
      return new window.BarcodeDetector({ formats: ["qr_code"] });
    } catch (error) {
      return null;
    }
  }

  async function scanFrame() {
    if (!scanning || busy) return;
    frameRequest = window.requestAnimationFrame(scanFrame);
    if (Date.now() - lastScanAt < 160 || video.readyState < 2) return;
    lastScanAt = Date.now();
    busy = true;
    try {
      var payload = await decodeImage(video);
      if (payload) {
        setStatus("detected");
        submitPayload(payload);
        return;
      }
    } catch (error) {
      setStatus("noDecoder");
    } finally {
      busy = false;
    }
  }

  async function startCamera() {
    if (window.isSecureContext === false) {
      setStatus("https");
      return;
    }
    if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== "function") {
      setStatus("unsupported");
      return;
    }
    startButton.disabled = true;
    setStatus("cameraError");
    var mobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent) ||
      (window.matchMedia && window.matchMedia("(pointer: coarse)").matches);
    try {
      stream = await navigator.mediaDevices.getUserMedia({
        video: mobile ? { facingMode: { ideal: "environment" } } : true,
        audio: false
      });
    } catch (error) {
      if (mobile && error && ["OverconstrainedError", "ConstraintNotSatisfiedError"].indexOf(error.name) !== -1) {
        try {
          stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
        } catch (fallbackError) {
          error = fallbackError;
        }
      }
      if (!stream) {
        startButton.disabled = false;
        if (error && (error.name === "NotAllowedError" || error.name === "PermissionDeniedError" || error.name === "SecurityError")) {
          setStatus("permission");
        } else if (error && (error.name === "NotFoundError" || error.name === "DevicesNotFoundError" || error.name === "NotReadableError")) {
          setStatus("noCamera");
        } else {
          setStatus("cameraError");
        }
        return;
      }
    }
    try {
      detector = await createDetector();
      if (!detector && typeof window.jsQR !== "function") {
        stopCamera();
        setStatus("noDecoder");
        return;
      }
      video.srcObject = stream;
      video.hidden = false;
      await video.play();
      scanning = true;
      stopButton.disabled = false;
      setStatus("off");
      scanFrame();
    } catch (error) {
      stopCamera();
      setStatus("cameraError");
    }
  }

  async function decodeFile(file) {
    var bitmap = null;
    var objectUrl = null;
    try {
      if (typeof window.createImageBitmap === "function") {
        bitmap = await window.createImageBitmap(file);
        return await decodeImage(bitmap);
      }
      var image = new Image();
      objectUrl = URL.createObjectURL(file);
      image.src = objectUrl;
      await new Promise(function (resolve, reject) {
        image.onload = resolve;
        image.onerror = reject;
      });
      return await decodeImage(image);
    } finally {
      if (bitmap && typeof bitmap.close === "function") bitmap.close();
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    }
  }

  startButton.addEventListener("click", startCamera);
  stopButton.addEventListener("click", stopCamera);
  imageInput.addEventListener("change", async function () {
    var file = imageInput.files && imageInput.files[0];
    if (!file) return;
    setStatus("noQr");
    detector = await createDetector();
    try {
      var payload = await decodeFile(file);
      if (payload) {
        setStatus("detected");
        submitPayload(payload);
      } else if (typeof window.jsQR !== "function" && !detector) {
        setStatus("noDecoder");
      } else {
        setStatus("noQr");
      }
    } catch (error) {
      setStatus("noQr");
    }
  });
  input.addEventListener("keydown", function (event) {
    if (event.key === "Enter") {
      event.preventDefault();
      if (typeof form.requestSubmit === "function") form.requestSubmit();
      else form.submit();
    }
  });
  window.addEventListener("pagehide", stopCamera);
  window.addEventListener("beforeunload", stopCamera);
})();
