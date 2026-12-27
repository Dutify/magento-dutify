#!/usr/bin/env bash
# Tags a release of both packages. Without --push it only checks and reports.
# Usage: dev/release/release.sh <version> [--push]
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
version=${1:?Usage: dev/release/release.sh <version> [--push]}
push=${2:-}
package=packages/module-landed-cost-graph-ql
split_repo=${SPLIT_REPO:-git@github.com:Dutify/magento-dutify-graph-ql.git}

fail() { echo "Error: $1" >&2; exit 1; }
[[ $version =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || fail "'$version' is not a version such as 1.0.0"
[ "$(git branch --show-current)" = main ] || fail "switch to main first"
[ -z "$(git status --porcelain)" ] || fail "there are uncommitted changes"
git fetch -q origin main --tags
[ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ] || fail "main is not in sync with GitHub"
[ -z "$(git tag -l "$version")" ] || fail "tag $version already exists"
grep -q "MODULE_VERSION = '$version'" Model/Config.php || fail "MODULE_VERSION in Model/Config.php is not $version"
grep -qE "^## $version \([0-9]{4}-[0-9]{2}-[0-9]{2}\)" CHANGELOG.md || fail "CHANGELOG.md has no dated entry for $version"

split=$(git subtree split --prefix="$package" HEAD 2>/dev/null)
echo "dutify/module-landed-cost $version          <- $(git rev-parse --short HEAD)"
echo "dutify/module-landed-cost-graph-ql $version <- $(git rev-parse --short "$split") ($split_repo)"

if [ "$push" != --push ]; then
  echo "Nothing was pushed. Run again with --push to release."
  exit 0
fi

git tag -a "$version" -m "Release $version"
# The GraphQL package first: it is harmless on its own, while the main tag announces the release.
git push "$split_repo" "$split:refs/heads/main" "$split:refs/tags/$version"
git push origin "refs/tags/$version"
