# Administrator TOTP

The administrator must provide both the password and a six-digit TOTP code. Authentication uses `scheb/2fa-bundle` and `scheb/2fa-totp` locally; no external authentication service is contacted. The single administrator remains configuration-backed: no user table or database migration is needed.

## Before deployment

1. Keep SSH/console access available until the first complete login has been verified.
2. Install the locked dependencies with the usual deployment command. Configure the secret **before opening administrator access**. An absent, empty or malformed secret refuses administrator authentication; it never falls back to password-only access.
3. On a private terminal, generate a new secret:

   ```bash
   APP_ENV=prod APP_DEBUG=0 php bin/console app:totp:generate
   ```

   This command prints a NEW random Base32 secret. It does not activate or save it and does not print the current secret. Do not send its output to CI logs, tickets, chat, shell history or an external QR-code service.

4. Save the generated value as `ADMIN_TOTP_SECRET` in the deployment's secret storage or the ignored `.env.local`:

   ```dotenv
   ADMIN_TOTP_SECRET='<generated-secret>'
   ```

   Do not copy the deterministic test fixture from the repository. Restrict the secret file to the application account and appropriate operators, for example permissions `0600`. Keep an encrypted/offline backup separate from the server and, ideally, from the password.
5. Add an account manually in an authenticator application (Aegis, 1Password, Google Authenticator, etc.):
   - issuer: `f43.me`;
   - account: `admin`;
   - secret: the generated Base32 value;
   - type: time-based (TOTP);
   - algorithm: SHA-1;
   - digits: 6;
   - period: 30 seconds.

   Manual entry deliberately avoids a QR-code dependency and any external provisioning service. If producing a QR code yourself, do it offline: the provisioning URI contains the secret.
6. Reload/restart PHP so workers use the updated secret. Use HTTPS and keep both the server and phone clocks synchronized (NTP/automatic time). No clock-drift window is enabled.
7. With SSH access still open, verify login with the password and then the authenticator code. Check that the dashboard is inaccessible after the password alone.

## Daily use

Open `/login`, submit the password, then complete `/2fa`. A successful code grants administrator access. The TOTP form accepts paste and password-manager/autofill input. “Cancel and sign out” abandons the pending login.

The existing login throttling also limits TOTP attempts. A recently accepted code cannot be reused for another login: wait for the next 30-second code when reconnecting. An application listener atomically checks and stores replay markers under a local lock, including equivalent codes containing spaces; this closes the check/write race between PHP workers. Markers are stored for 60 seconds under `var/security-cache`, outside the Symfony kernel cache, so ordinary cache clearing does not erase them. Keep this directory private and writable by PHP; do not clear it to work around an authentication failure. The implementation is intended for one PHP instance; multiple instances require shared limiter/replay storage.

Existing password-only sessions from before this change are invalidated: the administrator must sign in again and complete TOTP. Neither the password hash nor the TOTP secret is serialized into the session. Changing either credential invalidates existing authenticated and pending-login sessions when they are next refreshed.

## Lost phone or recovery

There is no public recovery endpoint, password-only bypass, trusted-device cookie or backup-code database.

- If the offline secret backup is available and the device was not compromised, import it into a replacement authenticator.
- Otherwise, connect through authorized SSH/console access, generate a NEW secret using the command above, replace `ADMIN_TOTP_SECRET`, enroll the replacement authenticator, and restart/reload PHP. Verify the complete login before closing the terminal.
- If compromise is suspected, rotate the password too, remove the old authenticator enrollment and investigate relevant access logs without collecting authentication codes or secrets.
- Without either an offline secret backup or authorized server access, recovery requires the hosting operator. Do not disable TOTP as a recovery mechanism.

Replacing the environment secret requires neither a database change nor deleting session/cache directories. Old sessions are rejected on their next refresh. Do not edit the production secret during an unrelated audit or test run.

## Tests

Only the `test` environment has a public deterministic fixture. Security tests cover the password-only boundary, invalid/missing CSRF tokens, TOTP throttling, code replay, secret-free session serialization and credential rotation. Never use the fixture outside tests.

See also the [official installation guide](https://symfony.com/bundles/SchebTwoFactorBundle/current/installation.html) and [TOTP provider documentation](https://symfony.com/bundles/SchebTwoFactorBundle/current/providers/totp.html).
