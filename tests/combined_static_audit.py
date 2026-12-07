from pathlib import Path
import re, shutil, subprocess, sys

root = Path(__file__).resolve().parents[1]
errors = []
for ext, command, check in [("php", "php", ["-l"]), ("js", "node", ["--check"])]:
    tool = shutil.which(command)
    if not tool:
        errors.append(f"{command} unavailable; {ext} syntax not checked")
        continue
    files = list(
        (root / "backend" if ext == "php" else root / "frontend").rglob("*." + ext)
    )
    for f in files:
        result = subprocess.run([tool, *check, str(f)], capture_output=True, text=True)
        if result.returncode:
            errors.append(f"{f.relative_to(root)}: {result.stderr or result.stdout}")
    print(f"{ext.upper()}: checked {len(files)} files")
html = (root / "frontend/workspace.html").read_text(encoding="utf8")
for ref in re.findall(
    r'(?:src|href)=["\'](/DriveEase/(?:frontend|backend)/[^"\']+)["\']', html
):
    path = root / ref.removeprefix("/DriveEase/").split("?", 1)[0]
    if not path.exists():
        errors.append(f"Missing linked asset: {ref}")
print("Legacy files retained:", len(list((root / "backend/legacy").rglob("*.php"))))
for e in errors:
    print("ERROR:", e)
sys.exit(bool(errors))
