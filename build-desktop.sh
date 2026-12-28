#!/usr/bin/env bash
set -euo pipefail

if [[ $# -eq 1 && "$1" == "--help" ]]; then
	printf '%s\n' \
		'Usage: ./build-desktop.sh [--build-only]' \
		'Build a local ad-hoc-signed macOS arm64 application and ZIP.' \
		'By default, quit My Portfolio, install it in /Applications and open it.' \
		'--build-only  Run npm ci, checks, compilation and packaging only.' \
		'Output: clients/desktop/artifacts/'
	exit 0
fi

INSTALL=true
if [[ $# -eq 1 && "$1" == "--build-only" ]]; then
	INSTALL=false
elif [[ $# -ne 0 ]]; then
	printf '%s\n' 'Unknown argument. Use --help for usage.' >&2
	exit 1
fi

if [[ "$(uname -s)" != "Darwin" ]]; then
	printf '%s\n' 'The desktop build requires macOS.' >&2
	exit 1
fi

DESKTOP_REPO_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
cd "$DESKTOP_REPO_DIR/clients/desktop"

ARTIFACTS_DIR="$PWD/artifacts/"
APP_ID='com.mistrfilda.portfolio.desktop'
APP_NAME='My Portfolio.app'
BUILT_APP="${ARTIFACTS_DIR}mac-arm64/$APP_NAME"
INSTALL_DIR=/Applications
INSTALLED_APP="$INSTALL_DIR/$APP_NAME"

if [[ "$INSTALL" == true && ! -w "$INSTALL_DIR" ]]; then
	printf 'Cannot write to %s. Use --build-only to skip installation.\n' "$INSTALL_DIR" >&2
	exit 1
fi

quit_portfolio() {
	osascript -l JavaScript - "$APP_ID" "$@" <<'JXA'
ObjC.import('AppKit')
function run(paths) {
	const id = paths.shift()
	const apps = $.NSRunningApplication.runningApplicationsWithBundleIdentifier(id).js
		.filter(app => paths.includes(app.bundleURL.path.js))
	for (const app of apps) app.terminate
	const deadline = Date.now() + 10000
	while (apps.some(app => !app.isTerminated)) {
		if (Date.now() >= deadline) throw new Error('Quit My Portfolio with Command-Q and try again.')
		// AppKit delivers termination updates through the main run loop.
		$.NSRunLoop.currentRunLoop.runUntilDate($.NSDate.dateWithTimeIntervalSinceNow(0.1))
	}
}
JXA
}

npm ci
npm run check
npm run build

# Packaging replaces this directory, including any copy launched from it.
if [[ "$INSTALL" == true ]]; then
	quit_portfolio "$BUILT_APP"
fi
npm run package:mac

if [[ -t 1 && "${TERM:-}" != dumb ]]; then
	ARTIFACTS_URL="$(node -p 'require("node:url").pathToFileURL(process.argv[1]).href' "$ARTIFACTS_DIR")"
	# Keep the URL visible for terminals that detect links but ignore OSC 8.
	printf 'Desktop build ready: \033]8;;%s\033\\%s\033]8;;\033\\\n' "$ARTIFACTS_URL" "$ARTIFACTS_URL"
else
	printf 'Desktop build ready: %s\n' "$ARTIFACTS_DIR"
fi

if [[ "$INSTALL" == false ]]; then
	exit 0
fi

bundle_id() {
	plutil -extract CFBundleIdentifier raw "$1/Contents/Info.plist"
}

if [[ -L "$INSTALLED_APP" || ( -e "$INSTALLED_APP" && "$(bundle_id "$INSTALLED_APP")" != "$APP_ID" ) ]]; then
	printf 'Refusing to replace an unexpected item at %s.\n' "$INSTALLED_APP" >&2
	exit 1
fi

# Stage on the destination volume so each move is a rename.
STAGING_DIR="$(mktemp -d "$INSTALL_DIR/.my-portfolio.XXXXXX")"
STAGED_APP="$STAGING_DIR/$APP_NAME"
PREVIOUS_APP="$STAGING_DIR/previous.app"
cleanup_install() {
	local status=$?
	if [[ $status -ne 0 && -d "$PREVIOUS_APP" ]]; then
		if [[ -e "$INSTALLED_APP" ]]; then
			mv "$INSTALLED_APP" "$STAGED_APP" || return 1
		fi
		mv "$PREVIOUS_APP" "$INSTALLED_APP" || return 1
		printf 'Restored %s.\n' "$INSTALLED_APP" >&2
	fi
	rm -rf "$STAGING_DIR"
}
trap cleanup_install EXIT

ditto "$BUILT_APP" "$STAGED_APP"
if [[ "$(bundle_id "$STAGED_APP")" != "$APP_ID" ]]; then
	printf 'Unexpected bundle identifier in %s.\n' "$BUILT_APP" >&2
	exit 1
fi
codesign --verify --deep --strict "$STAGED_APP"

quit_portfolio "$INSTALLED_APP" "$BUILT_APP" "${ARTIFACTS_DIR}$APP_NAME"
if [[ -e "$INSTALLED_APP" ]]; then
	mv "$INSTALLED_APP" "$PREVIOUS_APP"
fi
mv "$STAGED_APP" "$INSTALLED_APP"
open "$INSTALLED_APP"
printf 'Installed and opened %s.\n' "$INSTALLED_APP"
