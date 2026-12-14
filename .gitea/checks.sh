#!/usr/bin/env bash
set -euo pipefail

# Last upstream commit before the TLD pricing and field catalogue work.
base=79bd9064dfd4ffc6acb368d9d1c54c7aa3edb17c
root=/opt/fossbilling

case "$1" in
    prepare)
        mkdir "$root"/{extension,upstream}
        git archive "$base" library | tar -x -C "$root/upstream"
        cp -a . "$root/extension/"
        ;;
    phpstan)
        cd "$root"
        # Generate the baseline with the same core, PHP and PHPStan as this job.
        src/vendor/bin/phpstan analyse upstream --configuration=phpstan.neon \
            --memory-limit=512M --no-progress --generate-baseline=upstream.neon
        sed -i 's|path: upstream/|path: extension/|g' upstream.neon
        printf '\nincludes:\n\t- upstream.neon\n' >> phpstan.neon
        fb-ci phpstan
        ;;
    style)
        # Compare only added lines before and after formatting both revisions.
        # Work on temporary copies so Pest always runs against the checkout.
        tmp=$(mktemp -d)
        trap 'rm -rf "$tmp"' EXIT
        git diff --name-only -z --diff-filter=ACMR "$base" HEAD -- '*.php' > "$tmp/files"
        added_lines() {
            git diff --no-index --no-color -U0 "$1" "$2" > "$tmp/diff" || [[ $? == 1 ]]
            sed -n '/^@@/,$ { /^+/p; }' "$tmp/diff"
        }
        failed=0
        while IFS= read -r -d '' file; do
            original="$root/upstream/$file"
            if [[ ! -f "$original" ]]; then
                "$root/src/vendor/bin/php-cs-fixer" fix --config="$root/.php-cs-fixer.dist.php" \
                    --using-cache=no --dry-run --diff "$file" || failed=1
                continue
            fi
            cp "$original" "$tmp/base.php"
            cp "$file" "$tmp/current.php"
            added_lines "$tmp/base.php" "$tmp/current.php" > "$tmp/before"
            "$root/src/vendor/bin/php-cs-fixer" fix --config="$root/.php-cs-fixer.dist.php" \
                --using-cache=no --quiet "$tmp/base.php" "$tmp/current.php"
            added_lines "$tmp/base.php" "$tmp/current.php" > "$tmp/after"
            if ! git diff --no-index "$tmp/before" "$tmp/after"; then
                echo "::error file=$file::Format the added lines in $file"
                failed=1
            fi
        done < "$tmp/files"
        exit "$failed"
        ;;
    *) exit 2 ;;
esac
