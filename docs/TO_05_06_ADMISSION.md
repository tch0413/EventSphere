# Admission control and history (TO-05 / TO-06)

Admission control groups camera scanning, QR image upload, signed-payload input from external scanners, and justified manual check-in. The server verifies each ticket inside the existing locked admission transaction before recording its first check-in. Staff still need the check-in permission and an active shift for the ticket's event/session.

Admission history is paginated on the server and can be filtered by search, event, session, staff (Admin), and date range. Staff can see only their own admission records; Admin can view and filter all records.

## Browser requirements and QR decoding

- Camera capture uses `getUserMedia` and requires a secure context. HTTPS and browser localhost exceptions (`localhost` / `127.0.0.1`) are supported; a LAN IP address over HTTP is not considered localhost. Grant camera permission in browser settings. Camera access is optional; QR image upload, signed payload entry, and justified manual check-in remain available.
- Mobile camera capture requests the environment-facing camera first and falls back to the browser's default camera if that constraint is unavailable. The scanner can switch among enumerated cameras, retries failed initialization, displays live video in a framed preview, and stops tracks when stopped, hidden, or leaving the scan tab.
- Camera frames and uploaded images are decoded locally with the bundled [jsQR 1.4.0](../assets/jsqr.min.js). It is distributed under Apache License 2.0; see [jsqr.LICENSE](../assets/jsqr.LICENSE).
- External scanners must enter the signed ticket payload as text. The server still performs signature, ticket status, event/session, staff permission, shift, eligibility, and duplicate checks; client-side QR decoding does not grant admission.
- Android, iOS, and desktop use the browser's standard `getUserMedia` and video APIs; device and browser permission policies vary. Physical-device compatibility still needs validation before production use.
