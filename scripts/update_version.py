import re
import subprocess
import sys
from pathlib import Path

UPDATED = []  # files whose version was synced

# ----------------------------------------------------------------------
# 1. PARSE ARGUMENTS  ->  update_version.py "Commit message" 0.1.01
# ----------------------------------------------------------------------
commit_msg = "KeyLion Pro update"
target_version = None  # None = bump the last number of the current version

version_pattern = re.compile(r"^v?(\d+\.\d+(?:\.\d+)?)$")
args = [a.strip().strip("“”\"'") for a in sys.argv[1:] if a.strip()]

# Version = last argument that looks like a version; everything else = commit message
version_idx = next(
    (i for i in range(len(args) - 1, -1, -1) if version_pattern.match(args[i])),
    None,
)
if version_idx is not None:
    target_version = version_pattern.match(args[version_idx]).group(1)
    args.pop(version_idx)
if args:
    commit_msg = " ".join(args)

repo_dir = Path(__file__).resolve().parent.parent
if not (repo_dir / "keylion-pro.php").exists():
    repo_dir = Path.home() / "Desktop" / "keylion-pro"
plugin_file = repo_dir / "keylion-pro.php"
readme_file = repo_dir / "readme.txt"  # optional: Pro is not on WordPress.org

if not plugin_file.exists():
    print(f"[ERROR] Plugin file not found: {plugin_file}")
    sys.exit(1)

if target_version is None:
    _m = re.search(r"\*\s*Version:\s*(\d+\.\d+\.)(\d+)",
                   plugin_file.read_text(encoding="utf-8"), re.IGNORECASE)
    # keep zero padding: 0.1.01 -> 0.1.02
    target_version = f"{_m.group(1)}{int(_m.group(2)) + 1:0{len(_m.group(2))}d}" if _m else "0.1.01"

target_version = target_version.lstrip("v")
tag_name = f"working-stable-v{target_version}"
branch_backup = f"backup/{tag_name}"

print(f"=== [KEYLION PRO] SYNCHRONIZING TO VERSION {target_version} ===")
print(f"=== [KEYLION PRO] COMMIT MESSAGE: '{commit_msg}' ===")

# ----------------------------------------------------------------------
# 2. UPDATE keylion-pro.php (header + KEYLION_PRO_VERSION)
# ----------------------------------------------------------------------
php_content = plugin_file.read_text(encoding="utf-8")
php_content = re.sub(
    r"(\*\s*Version:\s*)[^\r\n]+",
    rf"\g<1>{target_version}",
    php_content,
    flags=re.IGNORECASE,
)
php_content = re.sub(
    r"(define\(\s*['\"]KEYLION_PRO_VERSION['\"]\s*,\s*['\"])[^'\"]+(['\"]\s*\);)",
    rf"\g<1>{target_version}\2",
    php_content,
)
plugin_file.write_text(php_content, encoding="utf-8")
UPDATED.append("keylion-pro.php")
print(f"[UPDATED] keylion-pro.php -> {target_version}")

# ----------------------------------------------------------------------
# 3. UPDATE readme.txt (only if one exists)
# ----------------------------------------------------------------------
if readme_file.exists():
    r_content = readme_file.read_text(encoding="utf-8")
    r_content = re.sub(r"(Stable tag:\s*)[^\r\n]+", rf"\g<1>{target_version}", r_content, flags=re.IGNORECASE)
    if f"= {target_version} =" not in r_content and "== Changelog ==" in r_content:
        r_content = r_content.replace(
            "== Changelog ==\n",
            f"== Changelog ==\n\n= {target_version} =\n* {commit_msg}\n",
            1,
        )
    readme_file.write_text(r_content, encoding="utf-8")
    UPDATED.append("readme.txt")
    print(f"[UPDATED] readme.txt -> {target_version}")
else:
    print("[INFO] No readme.txt in Pro, skipping.")

# ----------------------------------------------------------------------
# 4. GIT AUTOMATION PIPELINE
# ----------------------------------------------------------------------
def run_git(cmd_args, allow_fail=False):
    res = subprocess.run(["git"] + cmd_args, cwd=repo_dir, capture_output=True, text=True)
    if res.returncode != 0 and not allow_fail:
        print(f"[GIT ERROR] Command 'git {' '.join(cmd_args)}' failed:\n{res.stderr.strip() or res.stdout.strip()}")
        sys.exit(1)
    return res

print("\n=== [KEYLION PRO] RUNNING REPOSITORY PIPELINE ===")

gi = repo_dir / ".gitignore"
if not gi.exists():
    gi.write_text(".DS_Store\n.patch-backups/\nnode_modules/\n*.zip\n", encoding="utf-8")
    print("[OK] created .gitignore")

run_git(["init"])
print("[OK] git init")

remotes = run_git(["remote"], allow_fail=True).stdout
if "origin" not in remotes.split():
    run_git(["remote", "add", "origin", "https://github.com/cygnusorbit/keylion-pro.git"])
    print("[OK] Added origin -> https://github.com/cygnusorbit/keylion-pro.git")

run_git(["branch", "-M", "main"])

run_git(["add", "-A"])
print("[OK] git add -A")

staged_lines = [
    l for l in run_git(["diff", "--cached", "--name-status"], allow_fail=True).stdout.splitlines()
    if l.strip()
]
kind_count = {"M": 0, "A": 0, "D": 0, "R": 0}
for _l in staged_lines:
    if _l[0] in kind_count:
        kind_count[_l[0]] += 1
total_changed = len(staged_lines)
print(
    f"[FILES] {total_changed} changed "
    f"(modified {kind_count['M']}, added {kind_count['A']}, "
    f"deleted {kind_count['D']}, renamed {kind_count['R']})"
)
for _l in staged_lines:
    print("   " + _l.replace("\t", "  "))

commit_res = run_git(["commit", "-m", commit_msg], allow_fail=True)
if commit_res.returncode == 0:
    print(f"[OK] git commit -m '{commit_msg}'")
elif "nothing to commit" in commit_res.stdout or "nothing to commit" in commit_res.stderr:
    print(f"[INFO] Working tree clean; commit '{commit_msg}' skipped.")
else:
    print(f"[GIT ERROR] commit failed:\n{commit_res.stderr.strip() or commit_res.stdout.strip()}")
    sys.exit(1)

run_git(["tag", "-a", "-f", tag_name, "-m", "Backup"])
print(f"[OK] git tag -a {tag_name} -m 'Backup'")

run_git(["branch", "-f", branch_backup])
print(f"[OK] git branch {branch_backup}")

print("[PUSHING] git push -u origin main --force-with-lease ...")
run_git(["push", "-u", "origin", "main", "--force-with-lease"])
print("[SUCCESS] Pushed cleanly to origin/main.")

print(
    f"[SUMMARY] version-synced files: {len(UPDATED)} ({', '.join(UPDATED) or 'none'}) | "
    f"files changed in commit: {total_changed}"
)
print(f"\n[COMPLETE] Version {target_version} updated, committed as '{commit_msg}', and pushed.")
