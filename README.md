# ONLINE GALLERY (v1.0.0)

**Free & Open-Source Private Personal Photo Gallery for Shared Hosting (InfinityFree / PHP 8.x + MySQL)**

> **Credits:** **memorables**, **AK33Studios** & **BB's Editz** ([youtube.com/@bbseditz](https://www.youtube.com/@bbseditz))  
> **License:** Free to Use under the [MIT License](LICENSE.txt)  
> **Release:** `v1.0.0` (Testing Release)

---

> [!WARNING]
> **IMPORTANT TESTING & SECURITY DISCLAIMER (v1.0.0)**
>
> **All security systems are implemented and working in this release** (protected `/private_storage/`, Apache `.htaccess` blocking, session authentication, CSRF tokens, login rate limiting, strict MIME/`getimagesize` upload validation, path-traversal checks, and expiring/revocable share tokens).
>
> **HOWEVER, THIS `v1.0.0` RELEASE IS FOR TESTING PURPOSES ONLY — NOT FOR OFFICIAL OR PRODUCTION USE.**
> - **Use this version at your own risk.**
> - **Images can potentially be leaked** (for example due to hosting `.htaccess` overrides, server misconfiguration, or testing-stage limitations).
> - **memorables, AK33Studios & BB's Editz are not responsible** for any image leaks, unauthorized access, or data loss.

---

## Download v1.0.0

- **Direct Download (`v1.0.0`):** [Download `online-gallery-v1.0.0.zip`](https://github.com/BharadwajEdits/online-gallery/releases/download/v1.0.0/online-gallery-v1.0.0.zip) from the [v1.0.0 GitHub Release](https://github.com/BharadwajEdits/online-gallery/releases/tag/v1.0.0).
- Inside the archive, upload **only the contents of `/htdocs/`** to your web server's `htdocs` (or `public_html`) folder.

---

## Screenshots

### 1. Personalized Setup Wizard (`/install/`)
![Setup Wizard — Personalized Gallery Identity](docs/screenshots/01-setup-wizard.png)

### 2. Private Administrator Login
![Private Administrator Login](docs/screenshots/02-login-screen.png)

### 3. Cinematic Dark Masonry Gallery
![Masonry Photo Gallery](docs/screenshots/03-masonry-gallery.png)

### 4. Fullscreen Lightbox & Metadata Inspector
![Fullscreen Lightbox Viewer](docs/screenshots/04-lightbox-viewer.png)

### 5. Administrator Dashboard & Audit Logs
![Administrator Dashboard](docs/screenshots/05-admin-dashboard.png)

---

## Complete Features

### Design & User Experience
- **Cinematic Dark Interface:** Near-black (`#080808`) background, charcoal (`#151515`) cards, silver accents, rounded surfaces, and Dark/Light theme switcher.
- **Opening Splash Screen:** Animated aperture emblem, personalized gallery title, credits badge, and smooth loading bar fade into login.
- **Gallery Views & Sorting:** Masonry, Grid, and Timeline layouts; sort by Newest First, Oldest First, Recently Uploaded, Recently Viewed, and Favorites; lazy pagination ("Load More").
- **Fullscreen Lightbox:** Previous/next keyboard & touch-swipe navigation, zoom in/out/reset, favorite toggle, original download, and collapsible Photo Details & Metadata Editor panel.
- **Mobile Responsive:** Dedicated mobile bottom navigation bar, slide-out menu, touch-friendly drag-and-drop upload, and swipeable lightbox.

### Setup Wizard & Personalization
- **8-Step Browser Installer (`/install/`):**
  1. Hosting compatibility check (PHP 8.x, `pdo_mysql`, GD, EXIF, Fileinfo, writable folders, upload limits).
  2. Personalized Gallery Identity (custom Website/Gallery Name with full UTF-8/apostrophe support, tagline, owner name, description, and optional custom logo).
  3. InfinityFree MySQL visual guide, PDO connection tester, and automatic creation + `SHOW TABLES` verification of all 13 tables.
  4. Storage & security configuration with live HTTP probe verifying `/private_storage/` is blocked.
  5. Administrator account setup (`password_hash`) with password strength meter.
  6. Credits, MIT license & testing disclaimer acknowledgment.
  7. Automated installation & verification.
  8. Installer lock (`config/installed.lock`) and **"YOUR GALLERY IS READY!"** launch screen.
- **Manual SQL Included:** `htdocs/database/install.sql` for phpMyAdmin import.

### Organization, Upload & AI
- **Upload Manager:** Drag-and-drop multi-file queue, preview thumbnails, per-file XHR progress bars, cancel support, SHA-256 duplicate pre-check, optional custom filename, topic/album/tag assignment, and conservative 8 MB default limit for InfinityFree.
- **Topics:** 9 built-in default topics (`Personal`, `Family`, `Friends`, `Travel`, `Events`, `Nature`, `Work`, `Screenshots`, `Other`) plus create/rename/delete/filter.
- **Albums & Collections:** Cover selection, descriptions, add/remove photos, sort order, custom collections, and album share links.
- **Tags & Places:** Popular tags, search/rename/delete, automatic EXIF GPS extraction, manual location assignment, and photos grouped by place (exact GPS coordinates hidden on public shares by default).
- **Optional External AI Detection:** Explicit opt-in toggle with privacy warning; supports OpenAI Vision, Google Gemini, or custom OpenAI-compatible endpoints with server-side credentials (never fakes AI output when unconfigured).
- **Trash & Duplicate Scanner:** Soft delete, restore, permanent delete, empty trash, and SHA-256 duplicate grouping.

### Security Architecture (Working in `v1.0.0` — For Testing Only)
- **Private Image Storage (`/private_storage/`):** Blocked from direct HTTP access via `.htaccess`; all thumbnails, previews, and originals are served exclusively through `api/image.php` after session or share-token authorization.
- **Path Traversal & File Validation:** Strict extension allowlist (`jpg`, `jpeg`, `png`, `webp`, `gif`), `finfo` MIME check, `getimagesize()` raster verification, randomized internal filenames (`bin2hex(random_bytes(16))`), and `realpath()` containment checks.
- **Authentication & API Hardening:** Single-admin private login (no guest browsing or public registration), `password_hash()`, `PDO` prepared statements (`ATTR_EMULATE_PREPARES => false`), CSRF tokens, login rate limiting (5 failed attempts / 15 min), session regeneration & idle timeout, and activity audit logs.
- **Private Expiring Share Links (`/share/<token>`):** Cryptographically random tokens, expiration presets (`1h`, `24h`, `7d`, `30d`, `custom`, `never`), optional password, download toggle, viewer-only mode, visit limits, instant revocation, and an isolated expired-link screen.

---

## How to Install

### Option A: InfinityFree Shared Hosting
1. **Create an InfinityFree account & website** in the Client Area.
2. **Create a MySQL database** in **Control Panel → MySQL Databases** and note your MySQL Hostname (`sqlXXX.infinityfree.com`), Database Name, Username, and Password.
3. **Upload files:** Extract `online-gallery-v1.0.0.zip` (or clone this repo) and upload everything **inside `/htdocs/`** into your hosting `/htdocs/` folder via FTP/FTPS (make sure `.htaccess` files inside `/htdocs/`, `/private_storage/`, `/config/`, `/database/`, and `/includes/` are uploaded).
4. **Run the Setup Wizard:** Open `https://yourdomain.com/install/` in your browser.
5. **Follow Steps 1–8:** Verify PHP & storage protection checks, enter your gallery name & MySQL details, create your admin account, and lock the installer.
6. *(Optional manual DB step)*: If preferred, import `htdocs/database/install.sql` manually in phpMyAdmin.

### Option B: Run Locally (PHP 8.x + MySQL/MariaDB)
1. Start MySQL/MariaDB and create an empty database (e.g., `online_gallery`).
2. Start PHP's local server pointing to `htdocs/`:
   ```bash
   php -S 127.0.0.1:8080 -t htdocs
   ```
   *(Note: PHP's built-in server does not process Apache `.htaccess` files; use Apache/XAMPP/Laragon for full `.htaccess` testing.)*
3. Open `http://127.0.0.1:8080/install/` and complete the wizard.

---

## Credits & License

- **Credits:** **memorables**, **AK33Studios** & **BB's Editz**
- **YouTube:** [https://www.youtube.com/@bbseditz](https://www.youtube.com/@bbseditz)
- **License:** Free to use under the [MIT License](LICENSE.txt).

> **Reminder:** `v1.0.0` is provided strictly for **testing only** — use at your own risk.
