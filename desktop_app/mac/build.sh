#!/bin/bash
# Makes the Mac app for Apple and Intel computers and its DMG:  desktop_app/mac/build.sh [out-folder]   (TEST=1: test build for http://127.0.0.1:3500, no DMG)
set -e
cd "$(dirname "$0")"; OUT="${1:-../../dist}"; mkdir -p "$OUT"; OUT="$(cd "$OUT" && pwd)"; V=1.0.0
W="$(mktemp -d)"; trap 'rm -rf "$W"' EXIT; A="$W/dmg/Studio Gallery.app"; mkdir -p "$A/Contents/MacOS" "$A/Contents/Resources"
for a in arm64 x86_64; do xcrun swiftc -O -swift-version 5 ${TEST:+-D TEST} -target $a-apple-macos13.0 main.swift -o "$W/$a" & done; wait
[ -f "$W/arm64" ] && [ -f "$W/x86_64" ]; lipo -create "$W/arm64" "$W/x86_64" -output "$A/Contents/MacOS/StudioGallery"
cp ../icon.icns "$A/Contents/Resources/"
cat > "$A/Contents/Info.plist" <<P
<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd"><plist version="1.0"><dict>
<key>CFBundleIdentifier</key><string>in.studiogallery.desktop${TEST:+.test}</string><key>CFBundleName</key><string>Studio Gallery</string><key>CFBundleDisplayName</key><string>Studio Gallery</string>
<key>CFBundleExecutable</key><string>StudioGallery</string><key>CFBundleIconFile</key><string>icon</string><key>CFBundlePackageType</key><string>APPL</string>
<key>CFBundleShortVersionString</key><string>$V</string><key>CFBundleVersion</key><string>1</string><key>LSMinimumSystemVersion</key><string>13.0</string><key>LSApplicationCategoryType</key><string>public.app-category.photography</string>
<key>NSHighResolutionCapable</key><true/><key>NSPrincipalClass</key><string>NSApplication</string><key>NSHumanReadableCopyright</key><string>studiogallery.in</string>
<key>NSDownloadsFolderUsageDescription</key><string>Photos and videos you download are saved here.</string><key>NSCameraUsageDescription</key><string>For the selfie that finds your photos.</string><key>NSMicrophoneUsageDescription</key><string>Only if a page you open records a video.</string>
<key>NSAppTransportSecurity</key><dict><key>NSAllowsLocalNetworking</key><true/></dict></dict></plist>
P
# With an Apple Developer ID:  SIGN="Developer ID Application: …" NOTARY=profile-name  desktop_app/mac/build.sh
codesign --force --options runtime ${SIGN:+--timestamp} --entitlements entitlements.plist --sign "${SIGN:--}" "$A"
if [ -n "$TEST" ]; then rm -rf "$OUT/Studio Gallery.app"; mv "$A" "$OUT/"; echo "$OUT/Studio Gallery.app"; exit; fi
ln -s /Applications "$W/dmg/Applications"; D="$OUT/StudioGallery-Mac.dmg"; rm -f "$D"
hdiutil create -quiet -volname "Studio Gallery" -srcfolder "$W/dmg" -fs HFS+ -format UDZO -imagekey zlib-level=9 "$D"
if [ -n "$NOTARY" ]; then codesign --sign "$SIGN" --timestamp "$D"; xcrun notarytool submit "$D" --keychain-profile "$NOTARY" --wait; xcrun stapler staple "$D"; fi
ls -lh "$D"
