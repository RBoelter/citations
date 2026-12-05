#!/bin/bash
# Copy into a plugin repo as .github/actions/tests.sh (same content works on
# every branch - it only cares about the plugin's own path). Sourced by
# pkp-github-actions' run-plugin-actions.sh once the app + this plugin are
# installed and built. Pattern verified against pkp/quickSubmit and
# pkp/oaiJats's real tests.sh.
set -e

PLUGIN_PATH=plugins/generic/citations

# Code style (PKP's own ruleset) and unit tests run first when the plugin has them: they take
# seconds, Cypress takes minutes. The CI job installs Composer's dev dependencies, which
# provide php-cs-fixer and PHPUnit.
if [ -f "$PLUGIN_PATH/.php-cs-fixer.php" ]; then
  PHP_CS_FIXER_IGNORE_ENV=1 php lib/pkp/lib/vendor/bin/php-cs-fixer fix --dry-run --diff \
    --config="$PLUGIN_PATH/.php-cs-fixer.php"
fi
if [ -f "$PLUGIN_PATH/phpunit.xml" ]; then
  (cd "$PLUGIN_PATH" && php ../../../lib/pkp/lib/vendor/bin/phpunit)
fi

# pkp-github-actions sets PKP_CYPRESS_BROWSER to a Chrome that Cypress 12 can
# drive (Chrome 158 breaks it, pkp/pkp-lib#13907); the runner's own Chrome is
# only the fallback for older versions of the action.
npx cypress run --headless --browser "${PKP_CYPRESS_BROWSER:-chrome}" \
  --config '{"specPattern":["plugins/generic/citations/cypress/tests/functional/*.cy.js"]}'
