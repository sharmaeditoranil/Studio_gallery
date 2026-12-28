#!/bin/bash
# Makes a studio's own Android app (Add-ons, "I want my app"):
#   mobile_app/studio_app.sh "Verma Films" vermafilms.com logo.png [version number: 1, 2, 3 …]
# The domain must already be live in Admin, Websites. Result: ~/Desktop/<name>_App with the .aab for the Play Store, the .apk to try, and the signing key.
# Keep that key folder safe: every later update of this app needs it. Send the studio its own Play Store developer account to publish it.
set -e
NAME="$1"; DOMAIN="$(echo "$2" | tr A-Z a-z | sed 's#^https*://##; s#^www\.##; s#/.*##')"; LOGO="$3"; V="${4:-1}"
[ -n "$NAME" ] && [ -n "$DOMAIN" ] && [ -f "$LOGO" ] || { sed -n 2,5p "$0"; exit 1; }
[[ "$DOMAIN" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]] || { echo "This is not a domain: $DOMAIN"; exit 1; }
T="$(cd "$(dirname "$0")" && pwd)/android"; LOGO="$(cd "$(dirname "$LOGO")" && pwd)/$(basename "$LOGO")"
OUT="${OUT:-$HOME/Desktop}/$(echo "$NAME" | tr -cs 'A-Za-z0-9' '_' | sed 's/_$//')_App"; mkdir -p "$OUT/key"
[ -n "$SKIP_CHECK" ] || curl -fsS -m 15 "https://$DOMAIN/api.php?r=me" | grep -q '"own":true' || { echo "https://$DOMAIN does not open the studio's pages yet. First make the domain live in Admin, Websites."; exit 1; }
# Package name from the domain: vermafilms.com -> com.vermafilms.app
ID="$(python3 -I -c 'import sys,re; print(".".join([re.sub(r"[^a-z0-9]","_",p) if p[0].isalpha() else "s"+re.sub(r"[^a-z0-9]","_",p) for p in reversed(sys.argv[1].split("."))]+["app"]))' "$DOMAIN")"
export JAVA_HOME="${JAVA_HOME:-$(ls -d /opt/homebrew/Cellar/openjdk@21/*/libexec/openjdk.jdk/Contents/Home | tail -1)}"
K="$OUT/key/app.jks"; P="$OUT/key/password.txt"
[ -f "$K" ] || { openssl rand -hex 16 > "$P"; "$JAVA_HOME/bin/keytool" -genkeypair -keystore "$K" -storepass:file "$P" -alias app -keyalg RSA -keysize 2048 -validity 10950 -dname "CN=Android App" 2>/dev/null; }
RES="$(mktemp -d)"; trap 'rm -rf "$RES"' EXIT
python3 - "$NAME" "$LOGO" "$RES" <<'PY'
import sys, os
from xml.sax.saxutils import escape
from PIL import Image
name, logo, res = sys.argv[1:]; im = Image.open(logo).convert('RGBA')
def put(folder, file, size, part, back=None):   # the logo in the middle; "part" is how much of the picture it fills
    d = f'{res}/{folder}'; os.makedirs(d, exist_ok=True); c = Image.new('RGBA', (size, size), back or (0, 0, 0, 0)); m = int(size * part); r = min(m / im.width, m / im.height); l = im.resize((max(1, int(im.width * r)), max(1, int(im.height * r))), Image.LANCZOS); c.alpha_composite(l, ((size - l.width) // 2, (size - l.height) // 2)); c.save(f'{d}/{file}'); return c
put('mipmap-xxxhdpi', 'ic_fg.png', 432, .56); put('drawable-xxxhdpi', 'ic_splash.png', 1152, .5)
for f in ('ic_mono.png',): c = put('mipmap-xxxhdpi', f, 432, .5); a = c.getchannel('A'); w = Image.new('RGBA', c.size, (255, 255, 255, 0)); w.putalpha(a); w.save(f'{res}/mipmap-xxxhdpi/{f}')
corner = im.getpixel((2, 2)); bg = '#%02X%02X%02X' % corner[:3] if corner[3] > 200 else '#FFFFFF'   # a logo on its own colour gets that colour behind it
os.makedirs(f'{res}/drawable', exist_ok=True); open(f'{res}/drawable/ic_bg.xml', 'w').write(f'<shape xmlns:android="http://schemas.android.com/apk/res/android" android:shape="rectangle"><solid android:color="{bg}" /></shape>')
os.makedirs(f'{res}/values', exist_ok=True); n = escape(name).replace("'", "\\'").replace('"', '\\"').replace('@', '\\@', 1) if name[0] == '@' else escape(name).replace("'", "\\'").replace('"', '\\"')
open(f'{res}/values/own.xml', 'w').write(f'<?xml version="1.0" encoding="utf-8"?>\n<resources><string name="app_name">{n}</string></resources>')
PY
cd "$T"; ./gradlew -q bundleRelease assembleRelease -PappId="$ID" -PappSite="https://$DOMAIN/" -PappCode="$V" -PappVersion="1.$((V - 1)).0" -PappKey="$K" -PappPass="$(cat "$P")" -PappRes="$RES"
cp app/build/outputs/bundle/release/app-release.aab "$OUT/PlayStore_v$V.aab"; cp app/build/outputs/apk/release/app-release.apk "$OUT/Try_on_phone_v$V.apk"
echo "Ready: $OUT"; echo "Package: $ID"
