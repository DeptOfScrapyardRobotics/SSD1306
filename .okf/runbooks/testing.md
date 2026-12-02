---
type: Runbook
title: Testing
description: The suite on fake buses and pins, run in a workbench beside unreleased framework and topside copies; never in the repo root.
tags: [testing, pest, workbench]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-02T03:14:52Z }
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

# Workbench

While the `gpio/*` 0.11.1 components and the topside release that carries `StatesFormat` are unreleased, the suite runs in a workbench, never the repo root:

* Copy the package's working tree (rsync or cp, not `git archive`: `.gitattributes` export-ignores `tests/`, so an archive of the package has no suite) without `vendor/`, `.git` and lock files to `<scratch>/dept-of-scrapyard-robotics/ssd1306`, beside `<scratch>/scrapyard-io/framework` and `<scratch>/venusian/topside`, each a `git archive` of a committed tree.
* In the scratch copy only, add path repositories pinned at 0.11.99:
  `composer config repositories.gpio '{"type":"path","url":"../../scrapyard-io/framework/src/GeneralPurposeIO/*","options":{"versions":{"gpio/contracts":"0.11.99","gpio/integrated-circuits":"0.11.99","gpio/nuts-and-bolts":"0.11.99","gpio/digital":"0.11.99","gpio/i2c":"0.11.99","gpio/spi":"0.11.99","gpio/pwm":"0.11.99","gpio/uart":"0.11.99"}}}'`,
  and `venusian-surface/contracts` and `venusian-surface/nuts-and-bolts` the same way from `../../venusian/topside/src/Surface/Contracts` and `../../venusian/topside/src/Surface/NutsAndBolts`.
* `composer update` (through a PHP 8.4), then `php84 vendor/bin/pest` and `zhp -d pcov.enabled=0 vendor/bin/pest`.
* After: delete the workbench. The repo keeps no path repository, `vendor/` or lock file.

# Related

* [hardware smoke](/runbooks/hardware-smoke.md)
