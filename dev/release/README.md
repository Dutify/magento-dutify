# Releasing

Both packages are developed in this repository and share one version. Packagist needs one repository
per package, so the GraphQL package is copied to `Dutify/magento-dutify-graph-ql` for each release.

1. Set the version in `Model/Config.php` (`MODULE_VERSION`) and the date in `CHANGELOG.md`.
2. Commit, push `main` and wait for CI to pass.
3. Run `dev/release/release.sh 1.0.0`. It checks the version and shows what it will push.
4. Run it again with `--push` to push the tags. Packagist picks up new tags on its own once both
   packages are registered there and its GitHub hook is active.
