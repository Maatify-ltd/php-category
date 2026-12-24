#!/usr/bin/env bash

set -euo pipefail

candidate="$1"
target="$2"
work="$3"
script_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"

fail() {
    printf 'Prepared release verification failed: %s\n' "$*" >&2
    exit 1
}

for format in git composer; do
    consumer_category_constraint="$(bash "$script_dir/check-release-presentation.sh" "$work/$format" "$target")"
    printf '%s archive presentation passed for %s.\n' "$format" "$target"
done

consumer="$work/clean-consumer"
mkdir -p "$consumer" "$work/clean-home" "$work/clean-tmp" "$work/clean-composer-home" "$work/clean-composer-cache"
isolated=(
    env -i
    "PATH=$PATH"
    "HOME=$work/clean-home"
    "TMPDIR=$work/clean-tmp"
    "COMPOSER_HOME=$work/clean-composer-home"
    "COMPOSER_CACHE_DIR=$work/clean-composer-cache"
)

# Synthetic local Composer metadata exposes the exact candidate TAR as a dist.
# Registry resolution stays enabled for the real Persistence dependency.
jq --arg target "$target" --arg sha "$candidate" --arg archive "file://$work/composer.tar" '
    {
        name: "maatify/category-release-verification",
        type: "project",
        "minimum-stability": "stable",
        "prefer-stable": true,
        repositories: [{
            type: "package",
            package: (. + {
                version: $target,
                dist: {type: "tar", url: $archive, reference: $sha}
            })
        }]
    }
' "$work/composer/composer.json" > "$consumer/composer.json"

"${isolated[@]}" composer --working-dir="$consumer" --no-interaction --no-plugins --no-scripts \
    require --prefer-dist --no-progress \
    "maatify/php-category:$consumer_category_constraint"
"${isolated[@]}" composer --working-dir="$consumer" --no-interaction --no-plugins --no-scripts check-platform-reqs --no-dev

jq -e --arg category "$consumer_category_constraint" '
    ."minimum-stability" == "stable"
    and .require == { "maatify/php-category": $category }
' "$consumer/composer.json" >/dev/null \
    || fail 'Clean Composer probe did not retain only the scoped Category allowance.'
jq -e --arg target "$target" --arg sha "$candidate" '
    .packages as $packages
    | [$packages[] | select(
        (.name == "maatify/php-category" and .version == $target
            and ."installation-source" == "dist" and .dist.type == "tar" and .dist.reference == $sha)
        or (.name == "maatify/php-persistence" and (.version | test("^v?1\\.[0-9]+\\.[0-9]+$"))
            and ."installation-source" == "dist" and (.dist.reference // "") != ""
            and .dist.reference == .source.reference)
    ) | {name, version, "installation-source", dist}]
    | select(length == 2 and all($packages[]; .name != "maatify/persistence"))
' "$consumer/vendor/composer/installed.json" \
    || fail 'Candidate or Persistence dist identity differs from the candidate or the published Stable Major 1 line.'
diff -qr "$work/composer" "$consumer/vendor/maatify/php-category"
(
    cd "$consumer"
    "${isolated[@]}" php -r '
        require "vendor/autoload.php";
        $factory = new ReflectionClass(\Maatify\Category\Factory\CategoryFactory::class);
        if ($factory->getFileName() !== realpath("vendor/maatify/php-category/src/Factory/CategoryFactory.php")) {
            exit(1);
        }
    '
)
printf 'Clean Composer candidate dist probe passed for %s at %s (synthetic local Category metadata; published Persistence dist).\n' "$target" "$candidate"
