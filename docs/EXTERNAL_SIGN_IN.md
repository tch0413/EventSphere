# EventSphere — external sign-in setup

This update adds Google, Microsoft and Apple OIDC sign-in to the shared login screen. It is opt-in per provider. No credentials, account passwords, tokens or external services are included. Existing accounts and email/password login are unchanged. New Google users can create a Customer account through sign-in.

## Database

Back up the existing database (structure and data). Apply the exact SQL in `database/migrations/0023_external_login_identities.sql` using phpMyAdmin against `eventsphere_db`. Do not disable development database isolation. Record the migration as manually applied if you use phpMyAdmin. Before merging, coordinate the migration number with the team and check `SHOW CREATE TABLE external_login_identities`.

## Server requirements

PHP cURL and OpenSSL extensions, trusted CA certificate bundle, HTTPS for a deployed site, a working database and valid provider applications. Check the extensions in XAMPP via `php -m`; enable the PHP extensions in `php.ini` if necessary, then restart Apache. Do not disable TLS verification. Use a separate app registration and secrets for production. Configure the callback exactly; do not derive it from HTTP Host headers. Do not log the callback query string, authorization codes or credentials in production.

Add the following keys to the existing ignored `config/database.local.php` returned array, or set them as server environment variables. Never commit them. Leave unconfigured provider values blank. Do not overwrite other config keys.

```php
'OIDC_CALLBACK_URL' => 'http://localhost/T4Y/oauth-callback.php',
'OIDC_GOOGLE_CLIENT_ID' => '',
'OIDC_GOOGLE_CLIENT_SECRET' => '',
'OIDC_MICROSOFT_CLIENT_ID' => '',
'OIDC_MICROSOFT_CLIENT_SECRET' => '',
'OIDC_MICROSOFT_TENANT' => 'consumers',
'OIDC_APPLE_CLIENT_ID' => '',
'OIDC_APPLE_CLIENT_SECRET' => '',
```

- Google: create a Web application OAuth client in Google Cloud/Google Auth Platform, configure the consent screen and testing users, register the exact callback URL under Authorized redirect URIs. Google login requests `openid email profile`; linking requests only `openid`. See https://developers.google.com/identity/openid-connect/openid-connect .
- Microsoft: register a Web application in Microsoft Entra, choose support for personal Microsoft accounts if using `consumers`, or set `OIDC_MICROSOFT_TENANT` to your specific Entra tenant GUID for organisational accounts. This implementation deliberately does not support the unrestricted `common` or `organizations` tenant selectors. Register the exact Web redirect URI and create a client secret (use the secret **value**). See https://learn.microsoft.com/en-us/entra/identity-platform/v2-protocols-oidc .
- Apple: requires a configured Sign in with Apple Services ID and registered HTTPS domain/return URL; localhost is deliberately disabled. Set the Services ID as client ID and the Apple-issued developer-signed, expiring client-secret JWT as the secret. Rotate it before expiry. This implementation requests only a code (no name/email scopes), so a top-level GET callback preserves the existing SameSite=Lax session. See https://developer.apple.com/documentation/signinwithapple/incorporating-sign-in-with-apple-into-other-platforms and https://developer.apple.com/documentation/signinwithapplerestapi/generate-and-validate-tokens . Follow official account eligibility/registration requirements; a team authorised account owner should configure provider credentials.

On deployment set `OIDC_CALLBACK_URL` to `https://YOUR-DOMAIN/YOUR-PATH/oauth-callback.php` with the correct path, register the same URI at each provider and configure secure cookies on the HTTPS host. Only show enabled provider buttons once the migration, extensions and credentials are present. Provider review/consent configuration and live testing may still be required.

## First use and account linking

1. First-time Google users can click Google directly. An unused, Google-authoritative verified address creates a Customer account and sign-in link atomically. Existing accounts must sign in normally and link; Microsoft and Apple remain link-only.
2. Open My Account > Password & security > Connected sign-in methods. Enter your current EventSphere password and select Connect for the desired provider.
3. Complete authentication on the provider's own page. Review the success message, sign out, then use the provider button.
4. Dual-role users still choose their workspace; booking return, forced password changes and MFA remain in effect.
5. Disconnect in the same section with your current password. The EventSphere password remains available. A provider identity cannot be linked to two EventSphere users. Replacing a linked identity requires disconnecting it first.

Automatic registration is Google-only, Customer-only and requires a verified Gmail or matching Google Workspace hosted address. The name is taken from the validated ID token (fallback: Google user); phone is initially blank and optional preferences are not collected. A randomly generated, discarded password is hashed to satisfy the existing schema; no password is given to the user. To set a password, sign out and use the existing Forgot password email OTP flow. This is needed for current-password-protected actions (including adding an Organiser workspace or disconnecting Google). No automatic linking by email, merging users or Staff/Administrator external sign-in. An existing email is never claimed, including disabled accounts. Database uniqueness constraints prevent competing registrations; a failed transaction leaves no partial account. Provider identity is bound by a hash of issuer, client ID and subject; only the hash, user ID, provider and creation time are stored. The selected provider, state, nonce and (where supported) PKCE verifier are server-session bound and expire after ten minutes. ID tokens are checked using the pinned provider JWKS, signature, issuer, audience, expiry and nonce. No access or refresh tokens are saved. Existing account throttling, account status and MFA still apply. If a public account gains a privileged role, an external-authenticated session is rejected. Do not treat the offline tests as a production security audit.

## Tests

Run `php tests/google_customer_registration_unit.php`, `php tests/external_auth_unit.php`, `php tests/role_login_smoke.php`, `php tests/workspace_selection_unit.php`, `php tests/portal_ui_smoke.php`. Then complete a real provider test on the actual host: first-time Google Customer creation, duplicate email rejection, repeat login, set password via email OTP, connect, sign out, sign in, cancel, unlink, verify MFA and booking return, test disabled/inactive and privileged accounts, and test the responsive layout and four languages. Test with each configured provider before release. No live provider or MariaDB transaction was tested in the patch-building environment.
