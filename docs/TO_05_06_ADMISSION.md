# Admission control and history (TO-05 / TO-06)

Admission control groups camera scanning, QR image upload, signed-payload input from external scanners, and justified manual check-in. The server verifies each ticket inside the existing locked admission transaction before recording its first check-in. Staff still need the check-in permission and an active shift for the ticket's event/session.

Admission history is paginated on the server and can be filtered by search, event, session, staff (Admin), and date range. Staff can see only their own admission records; Admin can view and filter all records.

## Browser requirements and QR decoding

- Camera capture uses `getUserMedia` and requires a secure context: deploy over HTTPS (or use a browser's localhost exception) and grant camera permission. Camera access is optional; image upload and external scanner input remain available without it.
- Mobile camera capture requests the environment-facing camera first and falls back to the browser's default camera if needed.
- The UI prefers the native `BarcodeDetector` API when a browser supports QR detection. The locally bundled [jsQR 1.4.0](../assets/jsqr.min.js) decoder is the fallback for QR images and camera frames. It is distributed under Apache License 2.0; see [jsqr.LICENSE](../assets/jsqr.LICENSE).
- External scanners must enter the signed ticket payload as text. The server still performs signature, ticket status, event/session, staff permission, shift, eligibility, and duplicate checks; client-side QR decoding does not grant admission.
- Browser/device compatibility has not been verified across physical Android, iOS, or desktop devices. Camera permissions, browser APIs, and image formats vary; test the target browsers and devices before production use.
