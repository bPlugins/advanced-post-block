#!/usr/bin/env bash
# Copies the built zip to a local folder after `npm run bundle`. Optional: without the folder it does
# nothing, so a build on another machine still finishes. Set BPL_ZIP_DIR to choose the folder.
set -euo pipefail

dest="${BPL_ZIP_DIR:-/Volumes/ExternalSSD/downloads}"

if [ -d "$dest" ]; then
	cp advanced-post-block.zip "$dest"/
	echo "Copied advanced-post-block.zip to $dest"
else
	echo "No $dest folder; the zip stays in the plugin folder."
fi
