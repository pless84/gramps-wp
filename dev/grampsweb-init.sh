#!/bin/sh
# Imports the Gramps example tree into the tree Gramps Web serves ("Example")
# with its photos, and creates two users:
#   owner/owner  (role 4 = Owner, can edit)
#   guest/guest  (role 0 = Guest, read-only, private records hidden)
set -e
MARK="$GRAMPS_DATABASE_PATH/.example-imported"
if [ ! -f "$MARK" ]; then
  # The container's entrypoint creates an empty "Example" tree; replace it.
  gramps -y -r Example >/dev/null 2>&1 || true
  gramps -y -C Example -i /venv/share/doc/gramps/example/gramps/example.gramps
  touch "$MARK"
fi
# The example tree's photos, where Gramps Web looks for media files.
mkdir -p "$GRAMPSWEB_MEDIA_BASE_DIR"
for f in /venv/share/doc/gramps/example/gramps/*.jpg /venv/share/doc/gramps/example/gramps/*.png; do
  [ -e "$GRAMPSWEB_MEDIA_BASE_DIR/$(basename "$f")" ] || cp "$f" "$GRAMPSWEB_MEDIA_BASE_DIR/"
done
python3 -m gramps_webapi --config /app/config/config.cfg user add owner owner --role 4 || true
python3 -m gramps_webapi --config /app/config/config.cfg user add guest guest --role 0 || true
python3 -m gramps_webapi --config /app/config/config.cfg search index-full
