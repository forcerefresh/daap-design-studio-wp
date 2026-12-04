# DAAP — Design Studio (WordPress Plugin)

Professional in-browser design studio for WordPress. Built on the [daap](https://github.com/forcerefresh/daap) editor core.

- **Plugin URI:** https://learn.daap.forcerefresh.io/wordpress
- **Requires WordPress:** 5.0+
- **Requires PHP:** 7.4+
- **License:** GPLv2 or later

---

## Repository layout

```
daap-design-studio-wp/
├── daap-design-studio.php      # Main plugin file (production — loads js/dist/index.js)
├── daap-design-studio-dev.php  # Dev mode override (loads from http://127.0.0.1:8080)
├── includes/
│   ├── crud/
│   │   ├── projects.php        # REST CRUD — projects
│   │   ├── templates.php       # REST CRUD — templates
│   │   ├── medias.php          # REST CRUD — media uploads
│   │   └── settings.php        # REST CRUD — settings
│   └── crud-common-callbacks.php  # Shared permission check
├── js/dist/index.js            # Production JS bundle (built by create-release.js)
├── css/                        # Admin styles
├── assets/                     # Static assets
├── create-release.js           # Release automation script
└── readme.txt                  # WordPress.org plugin readme
```

---

## Development setup

### Prerequisites

- MAMP (or any local WordPress stack)
- Node.js 18+, Yarn
- [`daap`](https://github.com/forcerefresh/daap) repo cloned locally with `integration/wp` checked out
- `yarn install` run from the `daap/` root

### Step 1 — Enable dev mode

`daap-design-studio-dev.php` must be present in this plugin root. When present, the plugin loads the editor from `http://127.0.0.1:8080/index.js` instead of the built `js/dist/index.js`.

### Step 2 — Build and watch

```sh
cd /path/to/daap/integration/wp
yarn dev      # Terminal 1 — rebuilds dist/index.js on every save
yarn serve    # Terminal 2 — serves dist/ on http://127.0.0.1:8080
```

### Step 3 — Open the editor

Open WordPress admin and navigate to **DAAP Design Studio**. After saving a file in `daap/`, wait for the watch rebuild then hard-refresh (`Cmd+Shift+R`).

> See [DEVELOPMENT.md](DEVELOPMENT.md) for the full local dev guide and troubleshooting.

---

## Building a release

The release script clones the `daap` repo, builds the WP bundle, and packages it into a `.zip` ready for WordPress.org or manual distribution.

### Prerequisites

- SSH access to `git@github.com:forcerefresh/daap.git`
- Dependencies installed in this plugin root: `yarn install`

### Steps

1. **Run the release script** from this plugin root:

   ```sh
   yarn create-release 1.0.30
   ```

   This will:
   - Clone `git@github.com:forcerefresh/daap.git` to a local `daap/` directory
   - Checkout `main` and pull latest
   - Run `yarn install` + `yarn build:app:wp`
   - Copy `daap/dist/index.js` → `js/dist/index.js`
   - Package everything into `releases/daap-design-studio-wp-v1.0.30.zip`

2. **Verify** the zip at `releases/daap-design-studio-wp-v1.0.30.zip`

3. **Upload** to WordPress.org or distribute manually

### What goes into the release zip

| Source | Zip path |
|--------|----------|
| `assets/` | `daap-design-studio/assets/` |
| `css/` | `daap-design-studio/css/` |
| `js/` | `daap-design-studio/js/` |
| `includes/` | `daap-design-studio/includes/` |
| `daap-design-studio.php` | `daap-design-studio/daap-design-studio.php` |
| `readme.txt` | `daap-design-studio/readme.txt` |

> `daap-design-studio-dev.php` is **never included** in the zip.
