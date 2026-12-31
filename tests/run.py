"""Tests a built package on a real MODX site.

run.py <scenario> <site folder> <new package> [<published package>]

new:        the new package alone on a blank site
upgrade:    the last published version first, then the upgrade, going back, and upgrading again
no-aliases: like new, on a MODX 3 site with its old class names switched off, as a later MODX 3 will have them

What each tag and page must give is in cases.php. The published version is held to the same answers,
except where a case says what it "was", so nothing changes by accident.
"""
import json, os, pathlib, re, subprocess, sys, time, urllib.error, urllib.request

scenario = sys.argv[1]
site, package = map(pathlib.Path, sys.argv[2:4])
old_package = pathlib.Path(sys.argv[4]) if scenario == "upgrade" else None
root = pathlib.Path(__file__).resolve().parent.parent
port = os.environ.get("TEST_PORT", "8080")
signature = package.name[: -len(".transport.zip")]
config = json.loads(subprocess.run(["php", "-r", f"echo json_encode(require '{root}/_build/build.config.php');"], capture_output=True, text=True, check=True).stdout)
extra = json.loads((root / "tests/packages.json").read_text())
namespace, version_key = config["namespace"], config["namespace"] + ".version"
failures, passed = [], 0


def check(label, condition, detail=""):
    global passed
    if condition:
        passed += 1
        print("  ok   " + label)
    else:
        failures.append(label)
        print(f"  FAIL {label}\n       {str(detail)[:2500]}")


def heading(text):
    print("\n" + text, flush=True)


def modx(command, *args):
    result = subprocess.run(["php", str(root / "tests/site.php"), str(site), command, *map(str, args)], capture_output=True, text=True)
    if "\nJSON:" not in result.stdout or result.returncode:
        sys.exit(f"site.php {command} failed\n{result.stdout[-3000:]}\n{result.stderr[-3000:]}")
    text, out = result.stdout.rsplit("\nJSON:", 1)
    return json.loads(out), re.sub(r"<[^>]+>", "", text)


def install(path):
    out, log = modx("install", path)
    return out["faults"], [line for line in log.splitlines() if re.search(r"\b(ERROR|FATAL)\b", line)]


def state():
    now = modx("state")[0]
    return {**now, **{k: now[k] or {} for k in ("snippets", "plugins", "settings")}}  # PHP sends an empty list as []


def ours(kind):
    """The code, name and events of this version's snippets or plugins, from the files."""
    found = {}
    for file in sorted((root / f"elements/{kind}").glob("*.php")):
        code = file.read_text()
        tag = lambda name: (re.search(rf"^ \* @{name} (.+)$", code, re.M) or [None, ""])[1].strip()
        found[tag("name")] = {"code": re.sub(r"^<\?php", "", code).strip(), "description": tag("description"), "events": [e.strip() for e in tag("PluginEvents").split(",") if e.strip()]}
    return found


def check_installed(listed_as):
    now = state()
    for kind in ("snippets", "plugins"):
        for name, wanted in ours(kind).items():
            is_now = now[kind].get(name) or {}
            check(f"{name} is this version's code, in its category", is_now.get("code", "").replace("\r\n", "\n").strip() == wanted["code"]
                  and is_now["description"] == wanted["description"] and is_now["category"] == config["category"] and is_now.get("events", []) == wanted["events"], is_now)
    check("one category and one namespace", (now["categories"], now["namespaces"]) == (1, 1), (now["categories"], now["namespaces"]))
    if config.get("version_setting"):
        check("version setting is " + config["version"], now["settings"].get(version_key) == config["version"], now["settings"])
    check("listed once in the package manager", now["listed"] == [f"{signature} as {listed_as}"], now["listed"])
    missing = [f for f in config["files"] if not (site / "core/components" / namespace / f).exists()]
    check("files are in place", not missing, missing)
    return now


def as_wanted(result, wanted):
    if isinstance(wanted, dict) and "crash" in wanted:
        return bool(result["crash"] and re.search(wanted["crash"], result["crash"]))
    if result["crash"]:
        return False
    if isinstance(wanted, dict):
        return bool(re.search(wanted["match"], result["output"], re.S))
    return result["output"] == wanted


def check_cases(old=False):
    heading("Tags, " + ("published version" if old else "this version"))
    for label, r in (modx("cases", *(["bare"] if scenario == "no-aliases" else []))[0] or {}).items():
        wanted = r["was"] if old and "was" in r else r["expect"]
        check(label, as_wanted(r, wanted), f"wanted {wanted!r}\n       got    {r['output']!r} {r['crash'] or ''}")
        if not old:
            check(label + ": no PHP faults", not r["faults"], r["faults"])
            if "logs" in r:
                check(label + ": says so in the log", re.search(r["logs"], "\n".join(r["log"])), r["log"])
            else:
                check(label + ": nothing in the log", not r["log"], r["log"])


def check_pages(old=False):
    pages = modx("pages")[0]
    if not pages:
        return
    heading("Pages, " + ("published version" if old else "this version"))
    names = "|".join(re.escape(n) for n in [*ours("snippets"), *ours("plugins")])
    php_log, modx_log = site / "test-php.log", site / "core/cache/logs/error.log"
    for log in (php_log, modx_log):
        log.unlink(missing_ok=True)
    command = ["php", "-d", "opcache.enable=0", "-d", "display_errors=0", "-d", "log_errors=1", "-d", "memory_limit=128M", "-d", f"error_log={php_log}", "-S", f"127.0.0.1:{port}", "-t", str(site)]

    def start():
        server = subprocess.Popen(command, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        for _ in range(50):
            try:
                urllib.request.urlopen(f"http://127.0.0.1:{port}/robots-test", timeout=5)
                break
            except urllib.error.HTTPError:
                break
            except OSError:
                time.sleep(0.1)
        return server

    server = start()
    try:
        for label, page in pages.items():
            wanted = {**page, **page.get("was", {})} if old else page
            for visit in ("first visit", "from MODX's cache"):
                try:
                    with urllib.request.urlopen(f"http://127.0.0.1:{port}/index.php?id={page['id']}", timeout=60) as reply:
                        status, body = reply.status, reply.read().decode()
                except urllib.error.HTTPError as error:
                    status, body = error.code, error.read().decode()
                except ConnectionError:  # a fatal error ends some builds of PHP's test server without a reply
                    status, body = 500, ""
                    server.kill()
                    server.wait()
                    server = start()
                ok = status == wanted.get("status", 200) and all(t in body for t in wanted.get("has", [])) and not any(t in body for t in wanted.get("lacks", [])) and ("body" not in wanted or body == wanted["body"])
                check(f"{label}, {visit}", ok, f"wanted {wanted}\n       got    {status} {body}")
    finally:
        server.terminate()
        server.wait()
    if not old:
        text = "".join(log.read_text(errors="replace") for log in (php_log, modx_log) if log.is_file())
        lines = [l for l in text.replace(str(site), "").splitlines() if re.search(rf"mod(snippet|plugin)/\d+\.include|components/{namespace}/|{names}|PHP (Fatal|Parse)", l, re.I)]
        check("no faults in the logs", not lines, lines[:8])


for needed in sorted((root / "needs").glob("*.zip")) if scenario != "no-aliases" else []:
    install(needed)
modx("set", "log_level", "3")
modx("prepare")

if old_package:
    heading(old_package.name)
    install(old_package)
    modx("name-package", old_package.name[: -len(".transport.zip")], extra["published"]["name"])
    check_cases(old=True)
    check_pages(old=True)
    own = [key for key in state()["settings"] if key != version_key]
    for key in own:
        modx("set", key, "the site's own")
    before = state()

    heading("Upgrade")
    faults, errors = install(package)
    check("no faults or errors while installing", not faults and not errors, (faults, errors))
    now = check_installed(extra["published"]["name"])
    check("the site's settings are kept", all(now["settings"][key] == "the site's own" for key in own), now["settings"])

    heading("Going back: Uninstall, with the restore choice")
    modx("uninstall", signature, 2)
    after = state()
    check("the published version's snippets, plugins and settings are back", all(after[k] == before[k] for k in ("snippets", "plugins", "settings")), after)
    for key in own:
        modx("set", key, extra["defaults"][key])
    heading("Upgrade again")
else:
    heading("New install")
faults, errors = install(package)
check("no faults or errors while installing", not faults and not errors, (faults, errors))
now = check_installed(extra["published"]["name"] if old_package else config["name"])
check("settings have their usual values", {k: v for k, v in now["settings"].items() if k != version_key} == dict(extra["defaults"] or {}), now["settings"])
check_cases()
check_pages()

heading("Install again")
for name in ours("plugins"):
    modx("disable", name, 1)
install(package)
now = check_installed(extra["published"]["name"] if old_package else config["name"])
for name in ours("plugins"):
    check(f"{name} was disabled and still is", now["plugins"][name]["disabled"])
    modx("disable", name, 0)
    install(package)
    check(f"{name} once enabled, stays enabled", not state()["plugins"][name]["disabled"])

heading("Uninstall")
modx("add-neighbour")
modx("uninstall", signature, 1)
now = state()
check("its snippets and plugins are gone", not set(now["snippets"]) & set(ours("snippets")) and not set(now["plugins"]) & set(ours("plugins")), now)
check("its files are gone", not (site / "core/components" / namespace).exists() or not config["files"])
check("the site's own snippet in the same category is still there", "Neighbour" in now["snippets"], list(now["snippets"]))

print(f"\n{passed} passed, {len(failures)} failed")
sys.exit(1 if failures else 0)
