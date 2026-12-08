# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.0] - 08 December 2026
### Added
- `store:view:detail` now accepts a store view ID or code and refuses to show the admin store

### Fixed
- `store:view:create` now saves the store view in the adminhtml area, so URL rewrites are generated for the new store view
- `store:view:update` now checks that the website ID is a positive integer and reports which store view it updated
- Store view names have Unicode whitespace and control characters trimmed, and invalid UTF-8 input now gives a clear error

### Changed
- composer.json now declares the `ext-pcre` requirement

## [1.0.1] - 26 November 2026
### Fixed
- Align PHP versions and add phpunit dev dependency
- Add integration tests for store view commands
- Validate store view input and escape console output

### Added
- Add --group-id and --inactive options to store:view:create

## [1.0.0] - 28 October 2026
### Fixed
- Fix type issue because of which the `update` command did not work

## [dev] - 2024
- Initial release
