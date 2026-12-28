#!/bin/bash
# CLI-диагностика модуля опросов (v76.5) — временно заменяет старый smoke_test.sh (хвост репо)
cd "$(dirname "$0")/.." || exit 1
php scripts/diag_polls_cli.php
