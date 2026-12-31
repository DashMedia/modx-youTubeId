"""Downloads packages from the MODX extras site and checks each is the file expected.

fetch-packages.py published|needs <folder>

published: the last version before this build script. needs: other extras the tests use.
"""
import hashlib, json, pathlib, sys, time, urllib.request

which, folder = sys.argv[1], pathlib.Path(sys.argv[2])
packages = json.loads((pathlib.Path(__file__).parent / "packages.json").read_text())
folder.mkdir(parents=True, exist_ok=True)
for package in [packages["published"]] if which == "published" else packages.get("needs", []):
    for attempt in range(4):
        try:
            data = urllib.request.urlopen(f"https://rest.modx.com/extras/download/?id={package['id']}", timeout=60).read()
            break
        except OSError:
            if attempt == 3:
                raise
            time.sleep(3)
    if hashlib.sha256(data).hexdigest() != package["sha256"]:
        sys.exit(f"{package['signature']} is not the expected file")
    (folder / f"{package['signature']}.transport.zip").write_bytes(data)
    print(package["signature"])
