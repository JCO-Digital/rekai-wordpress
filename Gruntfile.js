const path = require("node:path");
const fs = require("node:fs");

/**
 * Converts a glob pattern to a RegExp
 * @param {string} glob - The glob pattern (e.g. "*.zip")
 * @returns {RegExp} - Regular expression that matches the glob pattern
 */
function globToRegExp(glob) {
  // Escape special regex characters except * and ?
  const escaped = glob.replace(/[.+^${}()|[\]\\]/g, "\\$&");

  // Convert glob wildcards to regex patterns
  const pattern = escaped
    .replace(/\*/g, ".*") // * matches any number of characters
    .replace(/\?/g, "."); // ? matches exactly one character

  // Create regex that matches the entire string
  return new RegExp(`^${pattern}$`);
}

/**
 * Tests if a filepath matches a glob pattern
 * @param {string} filepath - The filepath to test
 * @param {string} pattern - The glob pattern to match against
 * @returns {boolean} - Whether the filepath matches the pattern
 */
function matchGlobPattern(filepath, pattern) {
  const regex = globToRegExp(pattern);
  return regex.test(filepath);
}

/**
 * Tests if a filepath is excluded by a .distignore entry.
 *
 * An entry matches the whole path, a leading directory, or any single path segment, so
 * "bin" excludes "bin/x" and "a/bin/x" but not "combine.js".
 * @param {string} filepath - The filepath to test, relative to the plugin root
 * @param {string} entry - The .distignore entry, e.g. "tests", "*.zip" or ".circleci/config.yml"
 * @returns {boolean} - Whether the entry excludes the filepath
 */
function isDistIgnored(filepath, entry) {
  const pattern = entry.replace(/^\/+|\/+$/g, "");
  if (pattern.includes("/")) {
    return (
      matchGlobPattern(filepath, pattern) || filepath.startsWith(pattern + "/")
    );
  }
  return filepath
    .split("/")
    .some((segment) => matchGlobPattern(segment, pattern));
}

module.exports = function (grunt) {
  "use strict";

  const distFile = fs.readFileSync(".distignore").toString();
  const ignoredFiles = distFile
    .split("\n")
    .map((line) => line.trim().replaceAll("\r", ""))
    .filter((line) => line.length > 0 && !line.startsWith("#"));

  // Project configuration
  grunt.initConfig({
    pkg: grunt.file.readJSON("package.json"),

    addtextdomain: {
      options: {
        textdomain: "rek-ai",
      },
      update_all_domains: {
        options: {
          updateDomains: true,
        },
        src: [
          "*.php",
          "**/*.php",
          "**/*.js",
          "!.git/**/*",
          "!bin/**/*",
          "!node_modules/**/*",
          "!tests/**/*",
          "!vendor/**/*",
          "!vendor-prefixed/**/*",
        ],
      },
    },

    wp_readme_to_markdown: {
      your_target: {
        files: {
          "README.md": "readme.txt",
        },
      },
    },

    makepot: {
      target: {
        options: {
          domainPath: "/languages",
          exclude: [
            ".git/*",
            "bin/*",
            "node_modules/*",
            "tests/*",
            "vendor/*",
            "vendor-prefixed/*",
            "plugin/*",
          ],
          mainFile: "rek-ai.php",
          potFilename: "rek-ai.pot",
          potHeaders: {
            poedit: true,
            "x-poedit-keywordslist": true,
          },
          type: "wp-plugin",
          updateTimestamp: true,
        },
      },
    },

    zip: {
      "skip-files": {
        router: function (filepath) {
          return filepath.replace(/^plugin\//, "");
        },
        src: ["plugin/**/*"],
        dest: "build/rek-ai.zip",
      },
    },

    copy: {
      dist: {
        files: [
          {
            expand: true,
            cwd: "./",
            src: [
              "**/*",
              "!node_modules/**",
              "!.wp/**",
              "!.idea/**",
              "!build/**",
              "!plugin/**",
              "!Gruntfile.js",
              "!Makefile",
            ],
            dest: "plugin/",
            // Remove empty directories
            filter: function (filepath) {
              // Skip if it's a directory
              if (grunt.file.isDir(filepath)) {
                return false;
              }
              // Don't copy files that are ignored by .distignore.
              return !ignoredFiles.some((entry) =>
                isDistIgnored(filepath, entry),
              );
            },
          },
        ],
      },
    },
  });

  grunt.loadNpmTasks("grunt-wp-i18n");
  grunt.loadNpmTasks("grunt-wp-readme-to-markdown");
  grunt.loadNpmTasks("grunt-zip");
  grunt.loadNpmTasks("grunt-contrib-copy");
  grunt.registerTask("default", ["i18n", "readme"]);
  grunt.registerTask("release", ["i18n", "readme", "zip"]);
  grunt.registerTask("i18n", ["addtextdomain", "makepot"]);
  grunt.registerTask("readme", ["wp_readme_to_markdown"]);
  grunt.registerTask("dist", ["copy"]);

  grunt.util.linefeed = "\n";
};
