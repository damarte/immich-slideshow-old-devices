# Immich Slideshow for old Devices with Management UI

[![Tests](https://github.com/damarte/immich-slideshow-old-devices/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/damarte/immich-slideshow-old-devices/actions/workflows/tests.yml)
[![Docker Image CI](https://github.com/damarte/immich-slideshow-old-devices/actions/workflows/docker-image.yml/badge.svg)](https://github.com/damarte/immich-slideshow-old-devices/actions/workflows/docker-image.yml)
[![Docker Pulls](https://img.shields.io/docker/pulls/damarte/immich-slideshow-old-devices)](https://hub.docker.com/r/damarte/immich-slideshow-old-devices)

> [!IMPORTANT]
> For versions of Immich prior to 3.x, use version 1.x of Immich Slideshow for old Devices. Immich v3 support fixed by [@dhruvb14](https://github.com/dhruvb14).

I added some stuff to this repo in order to get it working with the Fully Kiosk Browser on a Nixplay w10a. Generally this should work on tablets with android 19 (4.4). The main slideshow is is at the root URL while the management is done at /management.php. The tablet itself is running fully kiosk's browser, and Tasker to reboot the browser upon reboot/crash.

A simple PHP-based slideshow application for Immich album photos, designed to work on older devices and browsers (iOS 9, old Android, ECMAScript 2009...). It displays photos from a specified Immich album in a full-screen slideshow format.

One day I decided to dust off two old iPads I had in a drawer (an iPad 2 and an iPad mini) to use them as digital photo frames, so my parents could see their granddaughter's photos from an album of my Immich instance.

I searched for projects already created for this purpose and found the great [Immich Kiosk](https://github.com/damongolding/immich-kiosk), it's a good project but it doesn't work on such old devices, so I decided to create a simple alternative but that works on older browsers and devices.

> [!NOTE]
> If your device supports [Immich Kiosk](https://github.com/damongolding/immich-kiosk), maybe you should use it before this project.

> [!IMPORTANT]
> **This project is not affiliated with [Immich](https://github.com/immich-app/immich)**

## Features

- Full-screen slideshow of Immich album photos
- Configurable slide transition time
- Configurable crossfade length [@FernandoJungblut](https://github.com/FernandoJungblut)
- Optional overlay with the photo date and the albums it belongs to [@FernandoJungblut](https://github.com/FernandoJungblut)
- Optional active hours: black screen outside them, like a frame that switches off at night [@FernandoJungblut](https://github.com/FernandoJungblut)
- Automatic WebP to JPEG conversion for better compatibility
- Customizable background color, as hex value or color name [@FernandoJungblut](https://github.com/FernandoJungblut)
- Optional random order for photos
- Configurable status bar style for iOS devices
- Automatic page reload after showing all photos
- Built-in image caching for better performance
- Filter images by orientation (landscape/portrait/all)
- Use your Immich favorites as a source, alone or combined with albums
- Use photos taken since a date, within a date range, or with an Immich tag as a source [@FernandoJungblut](https://github.com/FernandoJungblut)
- Run without Docker, on a Linux host, LXC container or VM [@FernandoJungblut](https://github.com/FernandoJungblut)
- Pause/resume slide
- Management UI [@JosephAntony1](https://github.com/JosephAntony1)
- Remote control support [@JosephAntony1](https://github.com/JosephAntony1)

## Requirements

- Docker and Docker Compose, or a Linux host/LXC/VM with Nginx and PHP-FPM 8.4+ (see [Running without Docker](#running-without-docker))
- Access to an Immich server
- Immich API key
- Album ID from your Immich server

## Installation

1. Clone this repository:

```bash
git clone https://github.com/yourusername/immich-slideshow-old-devices.git
cd immich-slideshow-old-devices
```

2. Copy the environment file and configure it:

```bash
cp .env.example .env
```

3. Edit the `.env` file with your settings:

```env
IMMICH_URL=http://your-immich-server:2283
IMMICH_API_KEY=your_api_key
ALBUM_ID=your_album_id,another_album_id
CAROUSEL_DURATION=5
BACKGROUND_COLOR=black
RANDOM_ORDER=false
STATUS_BAR_STYLE=black-translucent
IMAGES_ORIENTATION=all
CROP_TO_SCREEN=true
IMAGE_QUALITY=preview
TRANSITION_SECONDS=1
SHOW_INFO=false
SHOW_CLOCK=false
SHOW_CONTROLS=false
MANAGEMENT_USER=
MANAGEMENT_PASSWORD=
```

## Usage

### Development

To run the application in development mode:

```bash
docker-compose up -d
```

> [!NOTE]
> The development Compose file bind-mounts `./public:/var/www/html`, which hides the ownership set in the Docker image. PHP-FPM runs as `www-data`, so saving settings from the management UI writes `config.json` into that mounted folder and needs it to be writable by `www-data`. If saving fails with `Unable to save configuration`, either make the folder writable (for example `sudo chown -R www-data:www-data public`) or use the production Compose file, which serves the files baked into the image. The container logs a warning at startup when this is the case.

### Production

For production deployment:

```bash
docker-compose -f docker-compose.prod.yml up -d
```

The application will be available at `http://localhost:8080`

### Make commands

A [`Makefile`](Makefile) wraps the common Docker workflows so no local PHP or Composer installation is needed:

| Command | Description |
| ------- | ----------- |
| `make help` | List all available targets |
| `make deps` | Build the test image and install PHP dev dependencies with Composer |
| `make start` | Start the application with Docker Compose (`up -d --build`) |
| `make stop` | Stop the application containers |
| `make restart` | Restart the application |
| `make status` | Show container status |
| `make logs` | Follow the application logs |
| `make shell` | Open a shell in the running application container |
| `make build` | Build the application image |
| `make test` | Run the full PHPUnit suite |
| `make test-unit` | Run unit tests only |
| `make test-integration` | Run integration tests only |
| `make test-compat` | Run the ES5/CSS compatibility guardrails only |
| `make lint` | Lint PHP files and validate `composer.json` |
| `make analyze` | Run PHPStan static analysis (level 6) |
| `make cs` | Check PHP code style with PHP-CS-Fixer |
| `make cs-fix` | Automatically fix PHP code style |
| `make audit` | Audit Composer dependencies for known vulnerabilities |
| `make coverage` | Run tests with code coverage using PCOV |
| `make ci` | Run lint, code style, PHPStan, audit and all tests locally |
| `make clean` | Remove test caches |

### Tests

The test suite uses PHPUnit:

- **Unit tests** cover `Configuration` (including atomic saves and deleting overrides), `ImmichApi` (with a fake HTTP client and asset ID validation), shared defaults/validation (`SettingsSchema`), Immich connection diagnostics (`ImmichDiagnostics`), management flash messages and auth (`ManagementFlash`, `ManagementAuth`), image dimension limits and thumbnail pass-through, `CurlHttpClient` timeouts, source parsing (`SourceParser`), color parsing (`Color`), slideshow options/service/controller, `ActiveHours`, management form validation (`ManagementSettings`), image cropping/encoding (`ImageProcessor`), and the Nginx/Docker/entrypoint configuration guardrails.
- **Integration tests** are a small end-to-end layer: they start the application with PHP's built-in server against a fake Immich API (`tests/fixtures/mock-immich.php`) and check the HTTP endpoints (`index.php`, `management.php`, `proxy.php`, `thumbnail.php`, `info.php`, `healthz.php`, `ready.php`): status codes, headers, sample rendering and error handling. Detailed parsing/validation cases live in the unit tests, so the full suite typically runs in under a second in the Docker test image.
- **Native app contract tests** (`tests/Integration/NativeAppContractTest.php`) pin the HTTP contract used by the companion native app: `manifest.php` JSON with photo IDs and the albums they are in, the mark on an album that could not be loaded, the same IDs in the slideshow page fallback, `proxy.php` returning JPEG or PNG images, and failures returning an error status instead of `200`.

The slideshow page (`index.php`, `assets/main.js` and `assets/main.css`) is kept compatible with old browsers (ES5, iOS 9 / Android 4.4). The guardrail tests fail if inline JS or `main.js` starts using modern syntax/APIs or if `main.css` introduces unsupported layout features. Run them alone with:

```bash
make test-compat
```

GitHub Actions runs these guardrails in a dedicated **Compatibility guardrails (ES5/CSS)** job on every push and pull request, and before publishing a Docker image on release.

Run everything with:

```bash
make test
```

`make deps` and `make test` use the development image defined in [`Dockerfile.test`](Dockerfile.test). GitHub Actions runs the unit and integration tests on PHP 8.4 and 8.5 for every push to `main` and every pull request.

### Code quality and security checks

- **PHPStan** runs at level 6 over `public/` and `tests/` (`phpstan.neon`); CI executes it on the PHP 8.5 matrix job.
- **PHP-CS-Fixer** checks the style rules in `.php-cs-fixer.dist.php`; CI fails on any diff. Use `make cs-fix` to apply them locally.
- **`composer audit`** runs in CI to fail on known vulnerable Composer dependencies.
- **Dependabot** (`.github/dependabot.yml`) opens weekly updates for Composer, GitHub Actions and Docker.
- GitHub Actions are pinned to commit SHAs; Dependabot keeps those pins updated.
- The release workflow builds the production image, scans it with **Trivy** and fails on `HIGH`/`CRITICAL` vulnerabilities before pushing to Docker Hub.
- `make coverage` is optional and uses **PCOV** from the test image; it is not part of the regular CI run so the test suite stays fast.

## Running without Docker

Docker is the recommended way to run the slideshow. If you prefer a plain host, an LXC container (for example on Proxmox) or a VM, the app only needs Nginx and PHP-FPM with the `gd` and `curl` extensions. Tested on Debian 13 (PHP 8.4); a 1 vCPU / 512 MB container is enough.

1. Install the packages:

```bash
apt update
apt install -y nginx php-fpm php-gd php-curl git
```

2. Copy the application:

```bash
git clone https://github.com/damarte/immich-slideshow-old-devices.git /opt/immich-slideshow
rm -rf /var/www/html/*
cp -r /opt/immich-slideshow/public/. /var/www/html/
chown -R www-data:www-data /var/www/html
```

`www-data` must own the folder because the management UI writes `config.json` there.

3. Configure PHP-FPM. It does not pass the system environment to PHP, so the settings go on the pool instead of a `.env` file. Append the lines from [`deploy/php-fpm-env.conf`](deploy/php-fpm-env.conf) to `/etc/php/8.4/fpm/pool.d/www.conf`, with your values, and raise the memory limit like the Docker image does:

```bash
echo "memory_limit=256M" > /etc/php/8.4/fpm/conf.d/99-immich-slideshow.ini
```

4. Configure Nginx with [`deploy/nginx.conf`](deploy/nginx.conf). The `nginx.conf` at the repository root is for the Docker image (PHP-FPM on TCP port 9000); on Debian PHP-FPM listens on a Unix socket:

```bash
cp /opt/immich-slideshow/deploy/nginx.conf /etc/nginx/sites-available/default
```

5. Check and start:

```bash
php-fpm8.4 -t && systemctl restart php8.4-fpm nginx
systemctl enable php8.4-fpm nginx
```

The slideshow is served on port 80 (`http://your-host/`). Replace `8.4` with your PHP version in the paths above (`ls /run/php/`).

To update, `git pull` in `/opt/immich-slideshow` and copy `public/` again, keeping `/var/www/html/config.json` if you use the management UI and `/var/www/html/.hidden-photos.json` if you hid photos.

## Environment Variables

| Variable             | Description                                          | Default           | Required |
| -------------------- | ---------------------------------------------------- | ----------------- | -------- |
| IMMICH_URL           | URL of your Immich server                            | -                 | Yes      |
| IMMICH_API_KEY       | Your Immich API key                                  | -                 | Yes      |
| ALBUM_ID             | Source(s) to display, comma separated: album IDs, `favorites`, `since:YYYY-MM-DD`, `range:YYYY-MM-DD..YYYY-MM-DD` or `tag:Name` (see [Photo sources](#photo-sources)) | -                 | Yes      |
| CAROUSEL_DURATION    | Time in seconds between slides                       | 5                 | No       |
| BACKGROUND_COLOR     | Background color of the slideshow: a hex value (`#000000`, `#000`) or a common color name (`black`, `white`, `gray`...). `CSS_BACKGROUND_COLOR` is accepted as an alias | black             | No       |
| RANDOM_ORDER         | Show photos in random order                          | false             | No       |
| STATUS_BAR_STYLE     | Style of the iOS status bar                          | black-translucent | No       |
| IMAGES_ORIENTATION   | Orientation of the images (landscape/portrait/all)   | all               | No       |
| CROP_TO_SCREEN       | Crop images to fill the screen (true) or fit (false) | true              | No       |
| IMAGE_QUALITY        | Image size requested from Immich (preview/fullsize), also configurable from the Management UI. `preview` is server-side resized and recommended; `fullsize` needs much more memory for large photos | preview           | No       |
| IMAGE_CACHE_DIR      | Directory for the optional server-side cache of processed images; empty disables it. Must be writable by the web server user and outside the web root | (empty)           | No       |
| IMAGE_CACHE_TTL      | Seconds a cached processed image stays valid         | 86400             | No       |
| IMAGE_CACHE_MAX_MB   | Approximate size limit of the image cache in MB; `0` means no limit | 256               | No       |
| TRANSITION_SECONDS   | Length of the crossfade between photos, in seconds (0.2 to 10). Keep it shorter than CAROUSEL_DURATION | 1                 | No       |
| SHOW_INFO            | Show the photo date (dd/mm/yyyy) and the albums it belongs to in the bottom-left corner | false             | No       |
| SHOW_CLOCK           | Show the time and date (dd/mm/yyyy) on the black sleep screen outside `ACTIVE_HOURS` | false             | No       |
| SHOW_CONTROLS        | Show buttons on the slideshow to go back, go forward and hide the current photo (see [On-screen buttons](#on-screen-buttons)) | false             | No       |
| ACTIVE_HOURS         | Show photos only between these hours (`HH:MM-HH:MM`, device clock). Outside them the screen stays black and nothing is loaded; the page reloads when the period starts. Ranges past midnight work (`18:00-02:00`). Empty means always on. Note: the backlight stays on, a web page can't turn the screen off | (empty)           | No       |
| RESTRICT_TO_ENABLED  | Only allow clients to request sources enabled in `ALBUM_ID` through the `album_id` query parameter; other values return `403`. Also limits `info.php` to enabled albums. Not a substitute for protecting `/management.php` or `proxy.php`/`thumbnail.php` (see [Security notes](#security-notes)) | false             | No       |
| MANAGEMENT_USER      | Optional HTTP Basic auth user for `/management.php`. Set together with `MANAGEMENT_PASSWORD` or leave both empty | (empty)           | No       |
| MANAGEMENT_PASSWORD  | Optional HTTP Basic auth password for `/management.php`. A `password_hash()` value (for example `$2y$10$...`) or plain text; prefer a hash | (empty)           | No       |

## Photo sources

`ALBUM_ID` (and the `album_id` query parameter) accepts a comma separated list of sources. Photos from all sources are combined:

| Source | Shows |
| ------ | ----- |
| `<album id>` | Photos in that album |
| `favorites` | Your Immich favorites |
| `since:2024-01-01` | Photos taken on or after that date |
| `range:2024-01-01..2024-12-31` | Photos taken within that range (both days included) |
| `tag:Family` | Photos with that Immich tag. Use the full path for nested tags (`tag:Trips/Beach`), case-insensitive |

Example: `ALBUM_ID=tag:Family,since:2025-06-01,your_album_id`

All sources return only images (no videos). Date and tag sources also leave out archived and hidden photos. Tag names containing commas are not supported. If your API key has restricted permissions, tag sources need `tag.read`.

## Management UI

You can override the environment variables using management UI, navigate to:

```
http://localhost:8080/management.php
```

The album grid includes a special "⭐ Favorites" card that shows your Immich favorites in the slideshow, selectable like any other album.

The management page also includes:

- **Album search** plus **Select visible** / **Clear visible** buttons and a selected-album counter.
- Inline validation instead of browser alerts.
- An **Open slideshow** link to preview the saved configuration.
- **Test Immich connection** to check reachability and the `album.read`, `asset.read` and `tag.read` permissions.
- **Reset to environment** to remove `config.json` and fall back to the environment/Compose configuration.
- **Post/Redirect/Get** after saving or resetting, so refreshing the page does not submit the form again.
- **Clock on sleep screen** setting to show the time and date outside `ACTIVE_HOURS`.
- **On-screen buttons** setting, and the list of **hidden photos** to show them again.
- **Restrict clients to enabled sources** setting (`RESTRICT_TO_ENABLED`), so `album_id` can only select subsets of the enabled sources.

Forms include a CSRF token and the page is sent with `Cache-Control: no-store`.

### Securing the management UI

Without credentials, anyone who can reach the app on port 8080 can change the slideshow settings. Set `MANAGEMENT_USER` and `MANAGEMENT_PASSWORD` together to enable HTTP Basic authentication (if only one is set, the management page fails closed with `503`). When both are empty or unset, the management page shows a warning banner at the top and the Docker entrypoint logs a warning at startup; partial configuration also logs a startup warning. Prefer a `password_hash()` output for the password, and serve the app over HTTPS or put it behind a reverse proxy that terminates TLS.

For example:

```bash
php -r 'echo password_hash("change-me", PASSWORD_BCRYPT), "\n";'
```

Then set `MANAGEMENT_USER=admin` and `MANAGEMENT_PASSWORD='$2y$10$...'`. Environment variables are visible to the container/host, so also restrict access to the app with your reverse proxy or firewall if it is exposed beyond your home network.

### Security notes

- `config.json` and dotfiles are denied by both bundled Nginx configurations, and every response includes `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN` and `Referrer-Policy`.
- Asset IDs are validated before they are used in Immich URLs; invalid IDs are rejected with `400`.
- `proxy.php` accepts `width` and `height` up to `4096` px per side and an 8 megapixel total budget (aspect ratio preserved); `width` and `height` default to `1920x1080`.
- Immich requests use 5 s connect and 30 s total timeouts by default. Internal error details are logged instead of returned to the browser.
- `config.json` is written atomically with mode `0600` so concurrent saves cannot corrupt it.
- `proxy.php`, `thumbnail.php` and `info.php` emit an `ETag` and answer matching `If-None-Match` requests with `304 Not Modified`.
- When `IMAGE_CACHE_DIR` is set, `proxy.php` stores processed images on disk keyed by asset, clamped size, crop, background and quality, and serves repeated requests without calling Immich or GD again. Writes are atomic, expired entries are removed and the oldest entries are pruned to stay within `IMAGE_CACHE_MAX_MB` (checked at most once per hour). Cache failures are ignored and fall back to normal rendering. Use a directory outside the web root that is writable by the web server user (for example `/tmp/immich-slideshow-cache` in Docker, which is ephemeral, or a mounted directory for persistence).
- `RESTRICT_TO_ENABLED=true` limits `album_id` to the sources enabled in `ALBUM_ID` (subsets are allowed, anything else returns `403`) and filters the album names returned by `info.php`. It is useful on networks with old tablets, but it is not authentication: `proxy.php` and `thumbnail.php` still serve any asset whose ID is known, and anyone who can reach `/management.php` can change the enabled sources or turn the restriction off. Protect `/management.php` with `MANAGEMENT_USER`/`MANAGEMENT_PASSWORD` and/or your reverse proxy for a locked-down setup.

### Health checks and resilience

- `GET /healthz.php` is a liveness probe that only checks Nginx + PHP-FPM are serving; it never contacts Immich and returns `200 ok` with `Cache-Control: no-store`.
- `GET /ready.php` is an optional readiness probe that verifies Immich is reachable with the configured API key (using a short timeout) and returns `200 {"status":"ok"}` or `503 {"status":"unavailable"}` without internal details. It requires `album.read` permission on the API key.
- The Docker image includes a `HEALTHCHECK` that calls `/healthz.php`, so a temporary Immich outage does not restart the container.
- If the slideshow cannot fetch photos, it returns `503` with `Retry-After: 15` and a minimal ES5-compatible page that refreshes itself every 15 seconds, keeping the configured background and status bar style.
- Failed slide images are skipped immediately instead of waiting for the slide duration; if every photo fails, the slideshow stops on a placeholder image rather than entering a reload loop.
- At the end of a photo cycle the slideshow refreshes its photos through `GET /manifest.php` using ES5 `XMLHttpRequest`, avoiding a full page reload; it falls back to a reload if the manifest request fails.
- When `SHOW_CLOCK=true`, the black sleep screen shows the local time and date (`dd/mm/yyyy`).
- The Docker entrypoint supervises Nginx and PHP-FPM: if either process exits, the other is stopped and the container exits with a non-zero status so Docker can restart it.

## On-screen buttons

With `SHOW_CONTROLS=true`, tapping the slideshow shows arrows on the left and right sides to go back and forward, and an eye in the bottom-right corner to hide the current photo. They disappear after 5 seconds without use. While they are visible, tapping the photo pauses or resumes the slideshow.

- Hiding asks for confirmation: the first tap turns the button red (`OK?`), the second one within 4 seconds hides the photo.
- Hidden photos are only left out of the slideshow (on every device) and `manifest.php`. Nothing is changed or deleted in Immich.
- To show them again, open **Hidden photos** on the management page.
- The IDs are stored in `.hidden-photos.json` next to `config.json`, so the folder must be writable by the web server user. In Docker without a mounted folder, both files are lost when the container is recreated.
- Anyone who can open the slideshow can hide photos while the buttons are enabled.

## Photo manifest

`GET /manifest.php` returns the photos as JSON. It takes the same query parameters as the slideshow. The slideshow uses it to refresh; native apps use it to tell the albums apart, so that one server can feed several frames and each shows the albums picked on it:

```json
{
  "photos": [
    {"id": "photo-1", "orientation": "landscape", "albums": ["album-1"]},
    {"id": "photo-2", "orientation": "portrait", "albums": ["album-1", "album-2"]}
  ],
  "albums": [
    {"id": "album-1", "name": "Dogs"},
    {"id": "album-2", "name": "Humans"},
    {"id": "album-3", "name": "Holidays", "error": true}
  ]
}
```

- `albums` lists every source of the request, in its order, and no other Immich albums. Favorites, tags and date ranges are listed too, with the source as `id` (e.g. `tag:Family`). With `RESTRICT_TO_ENABLED=true`, only enabled sources can be requested, so the list contains only those.
- `name` is the `id` when Immich does not tell the name.
- `"error": true` means that the album could not be loaded just now, for example because Immich did not answer in time, or because the album was deleted or the API key can no longer read it (older Immich versions return an empty album in that case, which is not marked). The other albums are still returned with status `200`, so that the slideshow goes on with them. **A client that keeps photos offline must not take the missing photos of such an album for removed ones.** To remove an album for good, disable it on the server: then it is no longer listed.
- If there are no photos at all, the response is `503`.

## Query Parameters

You can override the environment variables using query parameters in the URL:

- `album_id`: Override the ALBUM_ID (can be comma separated). Use the special value `favorites` to show your Immich favorites, e.g. `?album_id=favorites` or `?album_id=favorites,your_album_id`. When `RESTRICT_TO_ENABLED=true`, only sources enabled in `ALBUM_ID` are accepted; any other value returns `403`
- `duration`: Override the CAROUSEL_DURATION
- `background`: Override the BACKGROUND_COLOR
- `random`: Override the RANDOM_ORDER (use 'true' or 'false')
- `status_bar`: Override the STATUS_BAR_STYLE (use 'default', 'black-translucent', or 'black')
- `orientation`: Override the IMAGES_ORIENTATION (use 'landscape', 'portrait', or 'all')
- `transition`: Override the TRANSITION_SECONDS
- `info`: Override the SHOW_INFO (use 'true' or 'false')
- `clock`: Override the SHOW_CLOCK (use 'true' or 'false')
- `hours`: Override the ACTIVE_HOURS (e.g. `07:00-23:00`)

Example:

```
http://localhost:8080/?random=true&duration=3
```

## Docker

```bash
docker compose up -d --build
```

## Related projects

- **[Photo Frame](https://github.com/dhruvb14/immich-slideshow-old-devices-native-app)** by [@dhruvb14](https://github.com/dhruvb14): native app for jailbroken iPads on iOS 9 and for Android 5 and later, using this server as its backend. Keeps photos on the device so the slideshow continues offline.

## License

[MIT License](LICENSE)
