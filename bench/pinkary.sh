#!/usr/bin/env bash
# Prepares pinkary.com, in its directory, for bench/pinkary.json's arms: its
# locked packages, the gate from this checkout beside them, its front end
# built and its .env made, as its own CI does. Its suite runs on the MySQL
# service the job starts.
set -euo pipefail
source "${GITHUB_WORKSPACE}/bench/gate.sh"
repository=$(jq -cn --arg url "${GITHUB_WORKSPACE}" '{type: "path", url: $url, options: {symlink: false}}')
composer config repositories.gate "${repository}"
# laravel/vet refuses a package it cannot fetch over https, as the gate from this checkout is.
composer config allow-plugins.laravel/vet false
composer install --no-interaction --no-progress
# Without scripts: its post-update hook runs laravel/boost, whose commands
# exist only once the .env this script makes later says the app is local.
# With every dependency, and symfony/yaml named: its lock holds packages older
# than the gate requires, and laravel/sail's symfony/yaml older than the gate
# allows, which only naming it moves.
bench_resolve require --dev --no-interaction --no-progress --no-scripts --with-all-dependencies \
  'nightworksio/mutation-gate:@dev' 'symfony/yaml:^8.1.11'
bench_versions pestphp/pest pestphp/pest-plugin-mutate phpunit/phpunit nightworksio/mutation-gate
# pinkary.com commits no lock of its front end, so its locked packages at the
# pinned commit are bench/pinkary/package-lock.json's. Its
# @tailwindcss/typography 0.5.20 pins postcss-selector-parser 6.0.10 exactly,
# below the release that fixes GHSA-rj75-hqrm-r3gf: the override that lock
# was made with lifts that one edge to a fixed 6.1, and npm ci needs it in
# package.json too.
jq --indent 4 '.overrides = {"@tailwindcss/typography": {"postcss-selector-parser": "^6.1.6"}}' \
  package.json > package.json.tmp
mv package.json.tmp package.json
cp "${GITHUB_WORKSPACE}/bench/pinkary/package-lock.json" package-lock.json
npm ci --no-audit --no-fund
npm run build
cp .env.example .env
php artisan key:generate
printf '.mutation-gate/\nbench-*.json\n' >> .gitignore
# Its "do not renders trending questions" test leaves the question's answer
# date to the factory, which draws one from the past year, and fails when it
# falls within the week the trending feed reads: pinned past that week.
TRENDING=$'$questionContent = \'Is this a trending question?\';\n\n    Question::factory()->create([\n' \
PINNED=$'        \'answer_created_at\' => now()->subDays(8),\n' \
perl -0pi -e 's/(\Q$ENV{TRENDING}\E)/$1$ENV{PINNED}/ or die "the trending test is not as pinned\n"' \
  tests/Unit/Livewire/Home/TrendingTest.php
# Each arm mutates app/Actions alone, judged by the whole suite: plain Pest by
# --path, and the gate by excluding the rest of what phpunit.xml's <source>
# lists, app, config and routes, as the trees a config declares are laid over
# those.
rest=""
for entry in app/*; do
  [[ ${entry} == app/Actions ]] && continue
  [[ -d ${entry} ]] && entry="${entry}/**"
  rest="${rest:+${rest}, }\"${entry}\""
done
bench_baselines app config routes
# The gate arm runs under pest.patch, so each run opens on the canary group, a
# test of its own, with the coverage map the gate measured, not on the whole
# suite under coverage again.
mkdir -p tests/Unit/Canary
printf '%s\n' '<?php' '' 'declare(strict_types=1);' '' \
  "test('the patched mutation run opens on this group', fn () => expect(true)->toBeTrue())->group('mutation-canary');" \
  > tests/Unit/Canary/MutationCanaryTest.php
jq -n --argjson rest "[${rest}]" '{runner: "pest", pest: {patch: true}, trees: [
  {path: "app", exclude: $rest}, {path: "config", exclude: ["config/**"]}, {path: "routes", exclude: ["routes/**"]}
]}' > bench-pest.json
bench_commit "pinkary.com"
bench_plain_copy
vendor/bin/mutation-gate pest:patch
