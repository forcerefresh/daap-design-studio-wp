# daap-design-studio — Local Development & Build Guide

## Architecture overview

The plugin loads a single IIFE JavaScript bundle (`js/dist/index.js`) into the WordPress admin. In production this bundle is built from the [daap](https://github.com/forcerefresh/daap) editor repo. In development it is served from a local HTTP server so you can iterate without reinstalling the plugin.

```
daap-design-studio/
├── daap-design-studio.php       # Main plugin file — enqueues js/dist/index.js (prod)
│                                #   or http://127.0.0.1:8080/index.js (dev)
├── daap-design-studio-dev.php   # When present: enables dev mode (port 8080)
├── js/dist/index.js             # Production bundle (committed after each release)
├── css/admin-style.css          # Plugin admin page styles
└── create-release.js            # Release automation script
```

The `daap/` subdirectory in the plugin root is **not committed** — it is cloned fresh by `create-release.js` each time you build a release.

---

## Local development

### Prerequisites

- MAMP (or any local WordPress stack) running at `http://localhost:8888`
- Node.js 18+, Yarn
- The [daap](https://github.com/forcerefresh/daap) repo cloned locally
- `daap/integration/wp/` checked out (the WP integration repo)

### Step 1 — Enable dev mode

`daap-design-studio-dev.php` should already exist in the plugin root. Verify it contains:

```php
define("DAAP_FORCEREFRESH_DEVELOPMENT_MODE", "true");
```

When this file is present, the plugin loads the editor from `http://127.0.0.1:8080/index.js` instead of the built `js/dist/index.js`.

To **disable** dev mode (use the built bundle), delete or rename this file.

### Step 2 — Build and watch

In the `daap/` project directory:

```sh
cd /path/to/daap
yarn build:app:wp --watch
```

Vite will rebuild `dist/index.js` every time you save a file. Initial build takes ~15 seconds; incremental rebuilds are faster.

### Step 3 — Serve on port 8080

In a separate terminal:

```sh
cd /path/to/daap
yarn start:wp-dist-server
```

This runs `http-server ./dist` and serves `dist/index.js` at `http://127.0.0.1:8080/index.js`.

> `http-server` defaults to port 8080, which matches the hardcoded URL in `daap-design-studio.php`.

### Step 4 — Open the editor

1. Open your local WordPress admin: `http://localhost:8888/wp-admin`
2. Navigate to **DAAP Design Studio** in the sidebar
3. The editor loads from your local build

After saving a file in `daap/`, wait for the build watcher to finish, then hard-refresh the browser tab.

---

## Building a release

The release script clones the daap repo, builds the WP bundle, and packages it into a `.zip` ready for WordPress.org or manual distribution.

### Prerequisites

- SSH access to `git@github.com:forcerefresh/daap.git`
- Dependencies installed in the plugin root: `yarn install` (if not already done)

### Steps

1. **Create a release branch in daap** (optional but recommended):
   ```sh
   cd /path/to/daap
   git checkout -b release-1.0.30
   git push origin release-1.0.30
   ```

2. **Run the release script** from the plugin root:
   ```sh
   cd /path/to/daap-design-studio
   yarn create-release 1.0.30
   ```

   This will:
   - Delete `js/dist/` and any existing `daap/` clone
   - Clone `git@github.com:forcerefresh/daap.git` to `daap/`
   - Run `yarn install` + `yarn build:app:wp`
   - Copy `daap/dist/index.js` → `js/dist/index.js`
   - Package everything into `releases/daap-design-studio-wp-v1.0.30.zip`

3. **Verify the zip** at `releases/daap-design-studio-wp-v1.0.30.zip`

4. **Update `js/dist/index.js`** in the plugin repo if you want the repo to reflect the latest built bundle (optional — the zip is self-contained).

### What goes into the release zip

| Source path | Zip path |
|---|---|
| `assets/` | `daap-design-studio/assets/` |
| `css/` | `daap-design-studio/css/` |
| `js/` | `daap-design-studio/js/` |
| `includes/` | `daap-design-studio/includes/` |
| `daap-design-studio.php` | `daap-design-studio/daap-design-studio.php` |
| `readme.txt` | `daap-design-studio/readme.txt` |

Note: `daap-design-studio-dev.php` is **not** included in the zip — dev mode is only for local development.

---

## Troubleshooting

**Editor shows a blank page or 404 for index.js**
- Check that `yarn serve` is running in `daap/integration/wp/`
- Verify `http://127.0.0.1:8080/index.js` is accessible in your browser
- Confirm `daap-design-studio-dev.php` exists in the plugin root

**Build fails with "Cannot find module" errors**
- Make sure `daap/integration/wp/` is checked out (the WP integration repo)
- Run `yarn install` in `daap/`

**Changes not reflected after save**
- The build watcher may still be running — check the terminal for `✓ built in Xs`
- Hard-refresh the browser tab (Cmd+Shift+R)
