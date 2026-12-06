"""One-shot importer helper. Pass connection via env vars; do not hardcode secrets."""
# Intentionally left without credentials after the successful Railway import.
# Re-run pattern (PowerShell):
#   $env:TB_DB_HOST="..."; $env:TB_DB_PORT="..."; $env:TB_DB_USER="root"
#   $env:TB_DB_PASS="..."; $env:TB_DB_NAME="railway"
#   python scripts/import_railway.py path\to\dump.sql
print("Credentials removed. Use env vars if you need to re-import.")
