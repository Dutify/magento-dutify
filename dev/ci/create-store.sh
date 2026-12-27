#!/usr/bin/env bash
# Creates a Magento code base with this module in app/code, for the integration tests.
# Usage: create-store.sh <magento version> <empty target directory> <module directory>
set -euo pipefail
version=$1 store=$2 module=$3
mirror=https://mirror.mage-os.org/

mkdir -p "$store"
cd "$store"
composer create-project --no-install --no-interaction --repository-url=$mirror \
  "magento/project-community-edition=$version" .

# Use the public mirror instead of repo.magento.com, which needs keys. Also leave out predis: every
# 2.x release has open security advisories, so Composer blocks it, and Magento only uses it when
# the redis extension is missing.
php -r '
  $file = "composer.json";
  $json = json_decode(file_get_contents($file), true);
  $json["repositories"] = [["type" => "composer", "url" => $argv[1]]];
  $json["replace"]["predis/predis"] = "2.4.1";
  file_put_contents($file, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
' "$mirror"
composer config --no-plugins allow-plugins.magento/magento-composer-installer true
composer config --no-plugins allow-plugins.magento/inventory-composer-installer true
composer config --no-plugins allow-plugins.laminas/laminas-dependency-plugin true
composer config --no-plugins allow-plugins.magento/composer-dependency-version-audit-plugin false
composer update --no-interaction --no-progress --prefer-dist

mkdir -p app/code/Dutify/LandedCost
tar -C "$module" -cf - --exclude=.git --exclude=./vendor --exclude=./packages . \
  | tar -xf - -C app/code/Dutify/LandedCost
cp -R "$module/packages/module-landed-cost-graph-ql" app/code/Dutify/LandedCostGraphQl
