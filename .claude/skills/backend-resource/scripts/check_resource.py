#!/usr/bin/env python3
"""Static checks for a backend-noxus resource slice.

Usage (from the backend-noxus root, on the host):
    python3 .claude/skills/backend-resource/scripts/check_resource.py Kennel
    python3 .claude/skills/backend-resource/scripts/check_resource.py AdoptionFollowUp --route adoption-follow-ups

Checks the conventions a code review tends to miss (tenant scoping, route
permissions, menu seeding, required tests). Exit code 1 if any ERROR.
It does not replace PHPUnit: run the full suite as well.
"""
import argparse
import re
import sys
from pathlib import Path

# Noxus-managed global lookups (ADR-0008): rows are global, so a bare
# `exists:table,id` is correct for them even though the column is nullable.
GLOBAL_LOOKUPS = {"species", "breeds", "animal_sizes", "animal_statuses", "tags"}

errors: list[str] = []
warnings: list[str] = []
passed: list[str] = []


def err(msg: str) -> None:
    errors.append(msg)


def warn(msg: str) -> None:
    warnings.append(msg)


def ok(msg: str) -> None:
    passed.append(msg)


def read(path: Path) -> str:
    return path.read_text(encoding="utf-8") if path.exists() else ""


def code(path: Path) -> str:
    """File contents without PHP comments, so prose doesn't trigger checks."""
    src = read(path)
    src = re.sub(r"/\*.*?\*/", "", src, flags=re.S)
    return re.sub(r"^\s*//.*$", "", src, flags=re.M)


def kebab_plural(name: str) -> str:
    kebab = re.sub(r"(?<!^)(?=[A-Z])", "-", name).lower()
    return kebab[:-1] + "ies" if kebab.endswith("y") else kebab + "s"


def tenant_tables(root: Path) -> tuple[set[str], set[str]]:
    """Return (org_owned, per_org_lookups) parsed from the migrations."""
    owned, lookups = set(), set()
    for mig in (root / "database/migrations").glob("*.php"):
        src = read(mig)
        for table in re.findall(r"Schema::(?:create|table)\('([a-z_]+)'", src):
            if re.search(r"foreignId\('organization_id'\)->nullable\(\)", src):
                lookups.add(table)
            elif "foreignId('organization_id')" in src:
                owned.add(table)
    owned -= lookups
    return owned, lookups - GLOBAL_LOOKUPS


def check_files(root: Path, name: str) -> dict[str, Path]:
    files = {
        "model": root / f"app/Models/{name}.php",
        "store_request": root / f"app/Http/Requests/{name}/StoreUpdate{name}Request.php",
        "dto": root / f"app/DTOs/{name}/{name}DTO.php",
        "service": root / f"app/Services/{name}Service.php",
        "resource": root / f"app/Http/Resources/{name}Resource.php",
        "controller": root / f"app/Http/Controllers/{name}Controller.php",
        "test": root / f"tests/Feature/{name}Test.php",
    }
    index = list((root / f"app/Http/Requests/{name}").glob("Index*Request.php"))
    if index:
        files["index_request"] = index[0]
    else:
        err(f"missing Index*Request in app/Http/Requests/{name}/")
    for key, path in files.items():
        if path.exists():
            ok(f"exists: {path.relative_to(root)}")
        else:
            err(f"missing file: {path.relative_to(root)}")
    return files


def check_model(src: str) -> None:
    if not src:
        return
    for trait in ("Auditable", "SoftDeletes"):
        (ok if re.search(rf"use [^;]*\b{trait}\b", src) else err)(f"model uses {trait}")
    (ok if "'organization_id'" in src else err)("model $fillable includes organization_id")


def check_dto(src: str) -> None:
    if not src:
        return
    if "organization_id" in src:
        err("DTO must not carry organization_id (the Service sets it from auth)")
    else:
        ok("DTO has no organization_id")


def check_service(src: str, name: str) -> None:
    if not src:
        return
    (ok if "function scoped(" in src else err)("service defines scoped()")
    (ok if "organization_id" in src else err)("service sets/filters organization_id")
    direct = re.findall(rf"\b{name}::(query|where|find|findOrFail|all|first)\b", src)
    if len(direct) > 1:
        err(f"service queries {name}:: directly {len(direct)}x; route every read through scoped()")
    else:
        ok("service reads go through scoped()")
    if re.search(r"->orWhere\(", src) and "function (Builder" not in src and "fn (Builder" not in src:
        warn("service uses orWhere: make sure it is grouped in where(fn ...) inside the org scope")


def check_requests(files: dict[str, Path], owned: set[str], lookups: set[str]) -> None:
    for key, level in (("store_request", err), ("index_request", warn)):
        src = code(files.get(key, Path("/nonexistent")))
        if not src:
            continue
        label = files[key].name
        for table in re.findall(r"'exists:([a-z_]+),", src):
            if table in owned or table in lookups:
                level(f"{label}: bare 'exists:{table},id' ignores the organization; use Rule::exists(...)->where(organization_id ...)")
        for match in re.finditer(r"Rule::exists\('([a-z_]+)'", src):
            table = match.group(1)
            window = src[match.end(): match.end() + 300]
            if (table in owned or table in lookups) and "organization_id" not in window:
                level(f"{label}: Rule::exists('{table}') without an organization_id constraint")
        if "messages()" not in src:
            err(f"{label}: missing PT-BR messages()")
    ok("request exists-rules checked against tenant tables")


def check_routes(root: Path, route: str, name: str) -> None:
    src = read(root / "routes/api.php")
    m = re.search(rf"Route::prefix\('{re.escape(route)}'\)(.*?)\n\}}\);", src, re.S)
    if not m:
        err(f"routes/api.php: no Route::prefix('{route}') group")
        return
    block = m.group(1)
    if "middleware('auth')" not in block.split("\n")[0]:
        err(f"route group '{route}' lacks middleware('auth')")
    lines = [l for l in block.splitlines() if re.search(r"Route::(get|post|put|patch|delete)\(", l)]
    id_seen = False
    for line in lines:
        path = re.search(r"Route::\w+\('([^']*)'", line).group(1)
        if f"check.permissions:{route}," not in line:
            err(f"route '{route}{path}' lacks check.permissions:{route},<action>")
        if "{id}" in path:
            id_seen = True
        elif "options" in path and id_seen:
            err(f"route '{route}{path}' is declared after a /{{id}} route and will never match")
        if line.strip().startswith("Route::delete") and f"check.permissions:{route},update" not in line:
            warn(f"route DELETE '{route}{path}': project convention gates delete with 'update'")
    ok(f"{len(lines)} routes in '{route}' group checked")


def check_menu(root: Path, route: str) -> None:
    seeders = root / "database/seeders"
    hit = [p for p in seeders.glob("*MenusSeeder.php") if f"'/{route}'" in read(p)]
    if not hit:
        err(f"no *MenusSeeder seeds the '/{route}' menu")
        return
    seeder = hit[0]
    ok(f"menu seeded in {seeder.name}")
    src = read(seeder)
    (ok if "ADMIN_ROLE" in src else err)(f"{seeder.name} grants role_menu to Role::ADMIN_ROLE")
    db = read(seeders / "DatabaseSeeder.php")
    (ok if f"{seeder.stem}::class" in db else err)(f"{seeder.stem} registered in DatabaseSeeder")


def check_test(src: str) -> None:
    if not src:
        return
    checks = {
        "another organization's record (404)": r"assertNotFound|assertStatus\(404\)",
        "missing permission (403)": r"assertForbidden|assertStatus\(403\)",
        "validation error (422)": r"assertUnprocessable|assertStatus\(422\)|assertJsonValidationErrors",
        "index scoped to the organization": r"function test_\w*(scoped|own_org|only_own|organization)\w*",
    }
    for label, pattern in checks.items():
        (ok if re.search(pattern, src) else err)(f"test covers {label}")


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("resource", help="StudlyCase model name, e.g. Kennel")
    parser.add_argument("--route", help="API route / permission name (default: kebab plural, e.g. kennels)")
    parser.add_argument("--root", default=".", help="backend-noxus root (default: cwd)")
    args = parser.parse_args()

    root = Path(args.root).resolve()
    if not (root / "artisan").exists():
        print(f"error: {root} is not the backend-noxus root (no artisan file)", file=sys.stderr)
        return 2
    name, route = args.resource, args.route or kebab_plural(args.resource)
    owned, lookups = tenant_tables(root)

    files = check_files(root, name)
    check_model(code(files["model"]))
    check_dto(code(files["dto"]))
    check_service(code(files["service"]), name)
    check_requests(files, owned, lookups)
    check_routes(root, route, name)
    check_menu(root, route)
    check_test(read(files["test"]))

    print(f"check_resource: {name} (route '{route}')\n")
    for msg in errors:
        print(f"  ERROR  {msg}")
    for msg in warnings:
        print(f"  WARN   {msg}")
    print(f"\n{len(passed)} passed, {len(warnings)} warnings, {len(errors)} errors")
    return 1 if errors else 0


if __name__ == "__main__":
    sys.exit(main())
