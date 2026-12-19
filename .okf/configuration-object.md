---
type: Reference
title: SSD1306Configuration
description: The panel's geometry and settings object — constructor fields and defaults, fromArray(), get/set by key, the glass and the supply.
resource: src/SSD1306Configuration.php
tags: [configuration, settings, com-pins]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-15T06:00:00Z }
sources:
  - id: config
    resource: src/SSD1306Configuration.php
    title: SSD1306Configuration
  - id: com
    resource: src/Breakouts/SSD1306COMPins.php
    title: SSD1306COMPins
---

# Fields

Ctor, all optional:[^config]

| Field | Default |
|---|---|
| `width` / `height` | 128 / 64 |
| `contrast` | 191 |
| `start_line` | 0 |
| `display_offset` | null → glass |
| `max_packet_size` | 1024 |
| `invert_display` | false |
| `orientation` | `NORMAL` |
| `com_pin_layout` | null → glass |
| `com_left_right_remap` | null → glass |
| `supply` | `CHARGE_PUMP` |
| `precharge` | null → `supply` |
| `data_clock` | null → `SSD1306DataClock(8, 1)`, 0x80 |
| `v_com_h` | `LEVEL_UNLISTED` (0x40) |
| `addressing_mode` | `HORIZONTAL_ADDRESSING_MODE` |

Internal, not ctor: `display_on` false, `fill_overlay_on` false, `charge_pump` from `supply`, `com_pins` from the glass and the two COM keys.

# fromArray

`SSD1306Configuration::fromArray(array $panel)`: ctor args by name, as a config entry's `panel`. Unknown key → `invalidProperty`.

# get / set

`get(key)` / `set(key, value)` on declared fields; unknown key → `invalidProperty`. `set` does not touch chip — panel setters do that, then `set`.

# Glass

`SSD1306Glass::forSize(width, height)`: how a size is usually wired. Alternative COM pins above 32 rows (128×64 → 0x12), sequential at 32 or fewer (128×32, 96×16 → 0x02), offset 0. 0xDA = `00 remap layout 0010`.[^com] Wrong layout blanks or doubles every other row.

# Supply

`CHARGE_PUMP` → 8D 14, pre-charge 1 discharge / 15 charge clocks (F1). `EXTERNAL_VCC` → 8D 10, 2 / 2 (22).

# Related

* [settings](/settings.md) · [wiring-config](/wiring-config.md)

[^config]: SSD1306Configuration
[^com]: SSD1306COMPins
