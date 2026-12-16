#!/usr/bin/env node
const fs = require("fs");
const path = require("path");
const { promisify } = require("util");
const exec = promisify(require("child_process").exec);
const archiver = require("archiver");
const { copy, remove } = require("fs-extra");

// Configuration
const SOURCE_REPO = "git@github.com:forcerefresh/daap.git";
const SOURCE_REPO_DIR = "daap";
const WP_INTEGRATION_REPO = "git@github.com:forcerefresh/daap-wp-integration.git";
const WP_INTEGRATION_DIR = "integration/wp";

const FILES_TO_ZIP = [
  { from: "assets", to: "daap-design-studio/assets" },

  { from: "css", to: "daap-design-studio/css" },
  { from: "js", to: "daap-design-studio/js" },
  { from: "includes", to: "daap-design-studio/includes" },

  {
    from: "daap-design-studio.php",
    to: "daap-design-studio/daap-design-studio.php",
  },
  { from: "readme.txt", to: "daap-design-studio/readme.txt" },
];

async function main() {
  // Check version argument
  if (process.argv.length < 3) {
    console.error(
      "Release version is missing. Usage: yarn create-release.js RELEASE_VERSION",
    );
    process.exit(1);
  }
  const version = process.argv[2];
  const releaseBranch = `release-${version}`;

  try {
    console.log(`Starting WP DAAP build process for release v${version}`);

    console.log("Delete js/dist directory...");
    await remove("js/dist");
    console.log("Delete daap directory...");
    await remove("daap");

    // 1. Clone daap repo
    console.log(`Cloning daap repository...`);
    await exec(`git clone ${SOURCE_REPO} ${SOURCE_REPO_DIR}`);

    // 2. Change directory and checkout release branch
    process.chdir(SOURCE_REPO_DIR);

    console.log(`Checking out ${releaseBranch}...`);
    await exec(`git fetch origin ${releaseBranch}`);
    await exec(`git checkout ${releaseBranch}`);

    // 3. Clone wp integration into integration/wp/
    console.log(`Cloning daap-wp-integration...`);
    await exec(`git clone ${WP_INTEGRATION_REPO} ${WP_INTEGRATION_DIR}`);

    // 4. Install dependencies and build
    console.log("Installing dependencies and building...");
    await exec("yarn cache clean");
    await exec("rm -rf node_modules yarn.lock package-lock.json");

    await exec("yarn install --force --ignore-engines");
    await exec("NODE_OPTIONS=--max-old-space-size=4096 node_modules/.bin/vite build --config integration/wp/vite.config.ts");

    // 5. Copy daap/dist files to js directory
    process.chdir("..");

    console.log("Copying files...");
    if (!fs.existsSync("js/dist")) {
      fs.mkdirSync("js/dist");
    }
    await copy("daap/dist/index.js", "js/dist/index.js");
    await copy("daap/dist/assets", "js/dist/assets");

    // 6. Create zip file
    console.log("Creating zip archive...");
    const zipOutputFilename = `releases/daap-design-studio-wp-v${version}.zip`;
    await createZip(FILES_TO_ZIP, zipOutputFilename);

    console.log("Build process completed successfully!");
    console.log(`Zip file created: releases/${zipOutputFilename}`);
  } catch (error) {
    console.error("Build failed:", error);
    process.exit(1);
  }
}

async function createZip(files, outputPath) {
  const output = fs.createWriteStream(outputPath);
  const archive = archiver("zip", { zlib: { level: 9 } });

  return new Promise((resolve, reject) => {
    output.on("close", () => resolve());
    archive.on("error", (err) => reject(err));

    archive.pipe(output);

    // Add each file/folder to the archive
    files.forEach(({ from, to }) => {
      if (fs.lstatSync(from).isDirectory()) {
        archive.directory(from, to);
      } else {
        archive.file(from, { name: to });
      }
    });

    archive.finalize();
  });
}

main();
