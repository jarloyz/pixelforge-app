# Slice fix-1 — story-close doc fixes (HU6)

Origin: security story_audit W1, I1, I2, residual (log mailer vs LOG_LEVEL) and guard info. Docs only.

## Files
- `/home/jarloyz/estudio/pixelforge-app/README.md`
- `/home/jarloyz/estudio/pixelforge-app/docs/MANUAL_TESTS.md`
- `/home/jarloyz/estudio/pixelforge-app/web/.env.example` (comment only)

## Changes
1. **W1:** replace `laravelsail/php85-composer:latest` with an image that exists. Verify with `docker manifest inspect <image>` or `docker pull` (e.g. `laravelsail/php84-composer:latest` with the `--ignore-platform-reqs` already present). Report the verification output.
2. **I1:** in MANUAL_TESTS.md, do not put the production key on the command line: use `read -rs PIXELFORGE_API_KEY` (then `export PIXELFORGE_API_KEY`) or read it from the server `.env`.
3. **I2:** add to the README production checklist: `.env` owned by the deploy user with `chmod 600`; `<deploy-user>` is not root.
4. **Log mailer accuracy:** Laravel's `log` mail transport writes at a level that may be below `LOG_LEVEL=warning` (verify in `web/vendor/laravel/framework` or `web/config/mail.php`/`config/logging.php`). If it is not written at warning, the README must say that in production with these settings password-reset emails are not delivered anywhere (accepted for the review period, DECISIONS #71), instead of "only reach the log".
5. **Guard info:** in `web/.env.example`, the log comment cites `DECISIONS #66`.

## Done when
Every changed line is accurate against the code/vendor (report what you checked); no hostnames, personal data or secrets; only the listed files changed.
