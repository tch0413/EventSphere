(function () {
  "use strict";

  var form = document.getElementById("admission-scan-form");
  if (!form) return;

  var uploadForm = document.getElementById("admission-upload-form");
  var video = document.getElementById("admission-camera");
  var canvas = document.getElementById("admission-frame");
  var input = document.getElementById("admission-qr");
  var imageInput = document.getElementById("admission-image");
  var uploadPayload = document.getElementById("admission-upload-payload");
  var startButton = document.getElementById("admission-camera-start");
  var stopButton = document.getElementById("admission-camera-stop");
  var switchButton = document.getElementById("admission-camera-switch");
  var retryButton = document.getElementById("admission-camera-retry");
  var placeholder = document.getElementById("admission-camera-placeholder");
  var stage = document.getElementById("admission-camera-stage");
  var status = document.getElementById("admission-camera-status");
  var statusMessage = document.getElementById("admission-camera-message");
  var scannerCard = document.querySelector(".admission-scanner-card");
  var stream = null;
  var frameRequest = 0;
  var scanning = false;
  var busy = false;
  var lastScanAt = 0;
  var cameraRequestId = 0;
  var cameras = [];
  var currentCameraIndex = -1;
  var preferredFacingMode = "environment";
  var mobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent) ||
    (window.matchMedia && window.matchMedia("(pointer: coarse)").matches);

  function setStatus(key, state) {
    statusMessage.textContent = status.dataset[key] || "";
    status.dataset.state = state || key;
  }

  function releaseStream() {
    cameraRequestId += 1;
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
    video.pause();
    video.srcObject = null;
    placeholder.hidden = false;
    stage.classList.remove("is-scanning");
    stopButton.disabled = true;
    switchButton.disabled = true;
  }

  function stopCamera() {
    releaseStream();
    startButton.disabled = false;
    retryButton.hidden = true;
    setStatus("off");
  }

  function submitPayload(payload, targetForm, targetInput) {
    if (!payload) return;
    targetInput.value = payload;
    stopCamera();
    if (typeof targetForm.requestSubmit === "function") {
      targetForm.requestSubmit();
    } else if (targetForm.checkValidity()) {
      targetForm.submit();
    }
  }

  function decodeImage(source) {
    if (typeof window.jsQR !== "function") throw new Error("QR decoder unavailable");
    var width = source.videoWidth || source.naturalWidth || source.width;
    var height = source.videoHeight || source.naturalHeight || source.height;
    if (!width || !height) return null;
    var scale = Math.min(1, 1280 / width);
    var frameWidth = Math.round(width * scale);
    var frameHeight = Math.round(height * scale);
    canvas.width = frameWidth;
    canvas.height = frameHeight;
    var context = canvas.getContext("2d", { willReadFrequently: true });
    context.drawImage(source, 0, 0, frameWidth, frameHeight);
    var pixels = context.getImageData(0, 0, frameWidth, frameHeight);
    var decoded = window.jsQR(pixels.data, pixels.width, pixels.height, {
      inversionAttempts: "attemptBoth"
    });
    return decoded ? decoded.data : null;
  }

  function scanFrame() {
    if (!scanning || busy) return;
    frameRequest = window.requestAnimationFrame(scanFrame);
    if (Date.now() - lastScanAt < 160 || video.readyState < 2) return;
    lastScanAt = Date.now();
    busy = true;
    try {
      var payload = decodeImage(video);
      if (payload) {
        setStatus("detected", "detected");
        submitPayload(payload, form, input);
        return;
      }
    } catch (error) {
      stopCamera();
      setStatus("noDecoder", "error");
      return;
    } finally {
      busy = false;
    }
  }

  function updateCameraList() {
    if (typeof navigator.mediaDevices.enumerateDevices !== "function") {
      cameras = [];
      switchButton.disabled = !mobile;
      return Promise.resolve();
    }
    return navigator.mediaDevices.enumerateDevices().then(function (devices) {
      cameras = devices.filter(function (device) {
        return device.kind === "videoinput";
      });
      var track = stream && stream.getVideoTracks()[0];
      var activeId = track && track.getSettings ? track.getSettings().deviceId : "";
      currentCameraIndex = cameras.findIndex(function (camera) {
        return camera.deviceId && camera.deviceId === activeId;
      });
      switchButton.disabled = cameras.length < 2 && !mobile;
    }).catch(function (error) {
      cameras = [];
      switchButton.disabled = !mobile;
      console.warn("Unable to enumerate cameras after permission was granted.", error);
    });
  }

  function cameraConstraints(deviceId) {
    if (deviceId) return { deviceId: { exact: deviceId } };
    if (mobile) return { facingMode: { ideal: preferredFacingMode } };
    return true;
  }

  function showCameraError(error) {
    startButton.disabled = false;
    retryButton.hidden = false;
    if (error && (error.name === "NotAllowedError" || error.name === "PermissionDeniedError")) {
      setStatus("permission", "error");
    } else if (error && (error.name === "SecurityError" || window.isSecureContext === false)) {
      setStatus("https", "error");
    } else if (error && (error.name === "NotFoundError" || error.name === "DevicesNotFoundError")) {
      setStatus("noCamera", "error");
    } else if (error && (error.name === "NotReadableError" || error.name === "TrackStartError")) {
      setStatus("cameraBusy", "error");
    } else {
      setStatus("cameraError", "error");
    }
  }

  async function startCamera(deviceId) {
    if (window.isSecureContext === false) {
      showCameraError({ name: "SecurityError" });
      return;
    }
    if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== "function") {
      startButton.disabled = false;
      retryButton.hidden = false;
      setStatus("unsupported", "error");
      return;
    }
    if (typeof window.jsQR !== "function") {
      startButton.disabled = false;
      retryButton.hidden = false;
      setStatus("noDecoder", "error");
      return;
    }

    releaseStream();
    startButton.disabled = true;
    retryButton.hidden = true;
    setStatus("starting", "starting");
    var constraints = { video: cameraConstraints(deviceId), audio: false };
    try {
      var requestId = cameraRequestId;
      var acquiredStream;
      try {
        acquiredStream = await navigator.mediaDevices.getUserMedia(constraints);
      } catch (error) {
        if (requestId !== cameraRequestId) return;
        if (!deviceId && mobile && error &&
            ["OverconstrainedError", "ConstraintNotSatisfiedError"].indexOf(error.name) !== -1) {
          acquiredStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
        } else {
          throw error;
        }
      }
      if (requestId !== cameraRequestId) {
        acquiredStream.getTracks().forEach(function (track) {
          track.stop();
        });
        return;
      }
      stream = acquiredStream;
      video.srcObject = stream;
      await video.play();
      if (requestId !== cameraRequestId) return;
      placeholder.hidden = true;
      stage.classList.add("is-scanning");
      scanning = true;
      stopButton.disabled = false;
      startButton.disabled = false;
      await updateCameraList();
      if (requestId !== cameraRequestId) return;
      setStatus("live", "live");
      scanFrame();
    } catch (error) {
      if (requestId !== cameraRequestId) return;
      releaseStream();
      showCameraError(error);
    }
  }

  async function decodeFile(file) {
    var bitmap = null;
    var objectUrl = null;
    try {
      if (typeof window.createImageBitmap === "function") {
        bitmap = await window.createImageBitmap(file);
        return decodeImage(bitmap);
      }
      var image = new Image();
      objectUrl = URL.createObjectURL(file);
      image.src = objectUrl;
      await new Promise(function (resolve, reject) {
        image.onload = resolve;
        image.onerror = reject;
      });
      return decodeImage(image);
    } finally {
      if (bitmap && typeof bitmap.close === "function") bitmap.close();
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    }
  }

  startButton.addEventListener("click", function () {
    startCamera();
  });
  retryButton.addEventListener("click", function () {
    startCamera();
  });
  stopButton.addEventListener("click", stopCamera);
  switchButton.addEventListener("click", function () {
    if (cameras.length > 1 && currentCameraIndex >= 0) {
      var nextIndex = (currentCameraIndex + 1) % cameras.length;
      startCamera(cameras[nextIndex].deviceId);
      return;
    }
    preferredFacingMode = preferredFacingMode === "environment" ? "user" : "environment";
    startCamera();
  });
  imageInput.addEventListener("change", async function () {
    var file = imageInput.files && imageInput.files[0];
    if (!file) return;
    setStatus("readingImage", "starting");
    try {
      var payload = await decodeFile(file);
      if (payload) {
        setStatus("detected", "detected");
        submitPayload(payload, uploadForm, uploadPayload);
      } else {
        setStatus("noQr", "error");
      }
    } catch (error) {
      setStatus(typeof window.jsQR === "function" ? "noQr" : "noDecoder", "error");
    }
  });

  input.addEventListener("keydown", function (event) {
    if (event.key === "Enter") {
      event.preventDefault();
      if (typeof form.requestSubmit === "function") form.requestSubmit();
      else form.submit();
    }
  });

  var initiallySelectedTab = document.querySelector('[data-admission-tab][aria-selected="true"]');
  if (initiallySelectedTab) {
    document.querySelectorAll(".admission-scanner-panel").forEach(function (panel) {
      panel.hidden = panel.id !== initiallySelectedTab.getAttribute("aria-controls");
    });
    scannerCard.dataset.activeTab = initiallySelectedTab.dataset.admissionTab;
  }

  document.querySelectorAll("[data-admission-tab]").forEach(function (tab) {
    tab.addEventListener("click", function () {
      var selected = tab.dataset.admissionTab;
      if (selected !== "scan") stopCamera();
      document.querySelectorAll("[data-admission-tab]").forEach(function (item) {
        var active = item === tab;
        item.classList.toggle("is-active", active);
        item.setAttribute("aria-selected", active ? "true" : "false");
      });
      document.querySelectorAll(".admission-scanner-panel").forEach(function (panel) {
        panel.hidden = panel.id !== tab.getAttribute("aria-controls");
      });
      scannerCard.dataset.activeTab = selected;
    });
  });

  document.addEventListener("visibilitychange", function () {
    if (document.hidden) stopCamera();
  });
  window.addEventListener("pagehide", stopCamera);
  window.addEventListener("beforeunload", stopCamera);
})();
