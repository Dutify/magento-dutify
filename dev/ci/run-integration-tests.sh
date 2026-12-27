#!/usr/bin/env bash
# Runs the module's integration tests in a Magento code base. See install-config-mysql.php for the
# environment variables. The test database is dropped and recreated.
# Usage: run-integration-tests.sh <magento directory> [directory for the JUnit report]
#
# Do not run this in a store you use: Magento's test framework adds test modules to app/code.
set -euo pipefail
store=$1
report=${2:-}

module=$store/app/code/Dutify/LandedCost
cp "$module/dev/ci/install-config-mysql.php" "$store/dev/tests/integration/etc/"

# Sample data would only slow the installation down.
TESTS_DISABLE_MODULES=$(
  { grep -hoE '<module name="Magento_[A-Za-z]*SampleData"' \
      "$store"/vendor/magento/module-*-sample-data/etc/module.xml 2>/dev/null || true; } \
    | cut -d'"' -f2 | sort -u | paste -sd, -
)
export TESTS_DISABLE_MODULES

if [ -n "$report" ]; then
  mkdir -p "$report"
  set -- --log-junit "$report/integration.xml"
else
  set --
fi

cd "$store/dev/tests/integration"
exec php -d memory_limit=3G ../../../vendor/bin/phpunit -c phpunit.xml.dist "$@" \
  ../../../app/code/Dutify/LandedCost/Test/Integration
