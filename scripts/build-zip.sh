#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLUGIN_SLUG="remesita-pay-for-woocommerce"
STAGE_DIR="$(mktemp -d)"
trap 'rm -rf "$STAGE_DIR"' EXIT

mkdir -p "$ROOT_DIR/dist" "$STAGE_DIR/$PLUGIN_SLUG"

rsync -a \
  --exclude='.git/' \
  --exclude='.github/' \
  --exclude='.DS_Store' \
  --exclude='**/.DS_Store' \
  --exclude='dist/' \
  --exclude='tests/' \
  --exclude='scripts/' \
  --exclude='node_modules/' \
  --exclude='vendor/' \
  "$ROOT_DIR/" "$STAGE_DIR/$PLUGIN_SLUG/"

OUT_ZIP="$ROOT_DIR/dist/${PLUGIN_SLUG}.zip"
rm -f "$OUT_ZIP"
(cd "$STAGE_DIR" && zip -rq "$OUT_ZIP" "$PLUGIN_SLUG")

echo "Built $OUT_ZIP ($(du -h "$OUT_ZIP" | awk '{print $1}'))"
