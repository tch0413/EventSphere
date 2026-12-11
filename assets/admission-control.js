(function () {
  "use strict";

  // Both Staff and Admin use this controller, including the preview-only page.
  var submitting = false;
  var submitTimer = 0;
  var finishLoading = null;
  var previousLabel = "";
  var loaderLabel = document.querySelector("[data-es-loader] .es-loading-label");
  var submittedForm = null;
  var lockedButtons = [];
  function resetSubmission() {
    window.clearTimeout(submitTimer);
    submitTimer = 0;
    if (finishLoading) finishLoading();
    finishLoading = null;
    if (loaderLabel && submittedForm) loaderLabel.textContent = previousLabel;
    if (submittedForm) submittedForm.removeAttribute("inert");
    document.body.classList.remove("admission-v2-loading");
    submittedForm = null;
    lockedButtons.forEach(function (button) { button.disabled = false; });
    lockedButtons = [];
    submitting = false;
  }
  document.querySelectorAll("[data-admission-stepper]").forEach(function (stepper) {
    var field = stepper.querySelector("input");
    var minus = stepper.querySelector('[data-admission-step="-1"]');
    var plus = stepper.querySelector('[data-admission-step="1"]');
    function update() {
      var n = Number(field.value);
      var error = stepper.closest("form").querySelector("[data-admission-selection-error]");
      if (error && n > 0) error.hidden = true;
      minus.disabled = !Number.isInteger(n) || n <= Number(field.min);
      plus.disabled = !Number.isInteger(n) || n >= Number(field.max);
    }
    [minus, plus].forEach(function (button) {
      button.addEventListener("click", function () {
        if (submitting) return;
        var n = Number(field.value) + Number(button.dataset.admissionStep);
        if (Number.isInteger(n) && n >= Number(field.min) && n <= Number(field.max)) field.value = String(n);
        update();
      });
    });
    field.addEventListener("input", update);
    update();
  });
  document.querySelectorAll("form[data-admission-delay]").forEach(function (targetForm) {
    targetForm.addEventListener("submit", function (event) {
      event.preventDefault();
      if (submitting || !targetForm.reportValidity()) return;
      // Avoid submitting an empty selection even if each individual category permits zero.
      var quantities = Array.from(targetForm.querySelectorAll("[data-admission-stepper] input"));
      if (quantities.length && !quantities.some(function (field) { return Number(field.value) > 0; })) {
        var error = targetForm.querySelector("[data-admission-selection-error]");
        if (error) error.hidden = false;
        quantities[0].focus();
        return;
      }
      submitting = true;
      submittedForm = targetForm;
      if (document.getElementById("admission-scan-form")) stopCamera();
      lockedButtons = Array.from(document.querySelectorAll("form[data-admission-delay] button[type=submit]:not(:disabled)"));
      lockedButtons.forEach(function (button) { button.disabled = true; });
      targetForm.setAttribute("inert", "");
      document.body.classList.add("admission-v2-loading");
      var delay = 0;
      if (window.esLoading && typeof window.esLoading.begin === "function") {
        if (loaderLabel) {
          previousLabel = loaderLabel.textContent;
          loaderLabel.textContent = targetForm.dataset.admissionLoading;
        }
        finishLoading = window.esLoading.begin();
        // Existing global loader has a 120 ms appearance threshold. Delay BEFORE POST,
        // never while database locks are held. Keep the loader visible through navigation.
        delay = Number(targetForm.dataset.admissionDelay) + 120;
      }
      submitTimer = window.setTimeout(function () {
        submitTimer = 0;
        HTMLFormElement.prototype.submit.call(targetForm);
      }, delay);
    });
  });
  window.addEventListener("pagehide", resetSubmission);
  window.addEventListener("pageshow", function (event) { if (event.persisted) resetSubmission(); });
  window.addEventListener("keydown", function (event) {
    // Only cancel a delay before the POST has been sent, never a committed admission.
    if (event.key === "Escape" && submitTimer) { event.preventDefault(); resetSubmission(); }
  });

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
    if (!payload || submitting) return;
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
    if (!scanning || busy || submitting) return;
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
    if (submitting) return;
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
  var uploadRequest = 0;
  imageInput.addEventListener("change", async function () {
    if (submitting) return;
    var request = ++uploadRequest;
    var file = imageInput.files && imageInput.files[0];
    if (!file) return;
    setStatus("readingImage", "starting");
    try {
      var payload = await decodeFile(file);
      if (request !== uploadRequest || submitting || scannerCard.dataset.activeTab !== "upload") return;
      if (payload) {
        setStatus("detected", "detected");
        submitPayload(payload, uploadForm, uploadPayload);
      } else {
        setStatus("noQr", "error");
      }
    } catch (error) {
      if (request !== uploadRequest || submitting) return;
      setStatus(typeof window.jsQR === "function" ? "noQr" : "noDecoder", "error");
    } finally {
      if (request === uploadRequest) imageInput.value = "";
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
      if (submitting) return;
      ++uploadRequest;
      imageInput.value = "";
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
