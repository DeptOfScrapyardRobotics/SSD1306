---
type: Runbook
title: Testing
description: The suite on fake buses and pins, on the published 0.12 components; CI on Ubuntu and macOS.
tags: [testing, pest, ci]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-19T17:30:00Z }
sources:
  - id: pest
    resource: tests/Pest.php
    title: tests/Pest.php
  - id: composer
    resource: composer.json
    title: Package manifest
---

# Rule

Recording fake buses and pins (`tests/Support`); no hardware. A send from memory is recorded as its `[address, length]` spans: the fakes read no memory, so no address in a test needs memory behind it.

# Running it

The `gpio/*` and `venusian-voyager/*` 0.12 components are on Packagist, so the suite needs no path repository:

* `composer update`, then `vendor/bin/pest`, both with the PHP under test. A release covers PHP 8.4, 8.5 and 8.6, each NTS and ZTS. Composer resolves for the PHP that runs it, so update again when the series changes.
* Afterwards delete `vendor/` and `composer.lock`: the repo keeps neither. A scratch copy keeps them out of it; make the copy from the working tree (rsync or cp), not `git archive`: `.gitattributes` export-ignores `tests/`, so an archive has no suite.

# CI

`.github/workflows/tests.yml` runs the suite on every push and pull request: Ubuntu 24.04 and macOS 15, PHP 8.4, 8.5 and 8.6, NTS and ZTS. On Ubuntu the PHP comes from packages.sury.org and the thread-safe one from the php-io-extensions apt repository; on macOS from Homebrew and, thread-safe, from shivammathur/php. No extension is installed: the suite needs none.

# Related

* [hardware smoke](/runbooks/hardware-smoke.md)
