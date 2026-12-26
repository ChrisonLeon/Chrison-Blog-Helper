#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
version="${1:-6.8}"
root="$PWD/.test-runtime/wp-$version"
mkdir -p "$root"
# Requires wp-cli and an empty disposable database. Never point at production DB.
: "${WP_TEST_DB_NAME:=cbh_wp_test}"
: "${WP_TEST_DB_USER:=cbh_wp_test}"
: "${WP_TEST_DB_PASS:=isolated-test-password}"
: "${WP_TEST_DB_HOST:=127.0.0.1:3306}"
[[ "$WP_TEST_DB_NAME" == cbh_wp_test ]] || { echo 'Only dedicated cbh_wp_test database is accepted'; exit 1; }
wp core download --version="$version" --path="$root"
wp config create --path="$root" --dbname="$WP_TEST_DB_NAME" --dbuser="$WP_TEST_DB_USER" --dbpass="$WP_TEST_DB_PASS" --dbhost="$WP_TEST_DB_HOST"
wp core install --path="$root" --url=http://127.0.0.1:18882 --title=CBH-test --admin_user=fixture-admin --admin_password='FixturePass2027!' --admin_email=fixture@example.invalid --skip-email
target="${CBH_TEST_TARGET:-new}"
if [[ "$target" == old && "${CBH_TEST_COMPAT:-}" == 1 ]]; then
    cp -R /legacy-compat/wordpress/blog-helper "$root/wp-content/plugins/"
else
    [[ "$target" == new ]] || exit 2
    cp -R blog-connectors/wordpress/blog-helper "$root/wp-content/plugins/"
fi
wp plugin activate blog-helper --path="$root"
wp option update blog_helper_options '{"secret_key":"fixture-connector-secret-2027","storys_mid":1,"storys_author":1}' --format=json --path="$root"
php -S 127.0.0.1:18882 -t "$root" > .test-runtime/wp-server.log 2>&1 &
pid=$!
trap 'kill "$pid" 2>/dev/null || true' EXIT
sleep 2
url='http://127.0.0.1:18882/index.php?rest_route=/blog-helper/v1/push'
expected=1
if [[ "$target" == new ]]; then
    python3 tests/integration/connectors.py "$url" wordpress
    if [[ "${CBH_TEST_COMPAT:-}" == 1 ]]; then
        for mode in old-rejected new-v1-rejected auto-v2; do php tests/integration/central-connector-compat.php "$mode" "$url"; done
        expected=2
    fi
else
    php tests/integration/central-connector-compat.php auto-v1 "$url"
    php tests/integration/central-connector-compat.php new-v2-probe "$url"
fi
CBH_EXPECTED="$expected" CBH_ASSERT_TARGET="$target" wp eval 'global $wpdb;$n=(int)getenv("CBH_EXPECTED");foreach(["wechat","status"] as $t){if((int)$wpdb->get_var("SELECT COUNT(*) FROM ".$wpdb->prefix."blog_helper_".$t)!==$n)throw new RuntimeException("Unexpected row count: ".$t);} $posts=get_posts(["post_type"=>"post","s"=>"CBH integration","numberposts"=>-1]);if(count($posts)!==$n)throw new RuntimeException("Unexpected post count");if(getenv("CBH_ASSERT_TARGET")==="new"){foreach($posts as $post){if($post->post_status!=="publish"||(int)$post->post_author!==1||!has_category(1,$post)||!has_tag("fixture",$post))throw new RuntimeException("Incorrect post author/category/tag");}}echo "PASS WordPress database counts, duplicate protection and publication assertions\n";' --path="$root"
if [[ "$target" == old && "${CBH_TEST_UPGRADE:-0}" == 1 ]]; then
    export CBH_UPGRADE_SNAPSHOT="$PWD/.test-runtime/wordpress-legacy-snapshot.json"
    CBH_UPGRADE_PHASE=before wp eval-file "$PWD/tests/integration/wp-upgrade-check.php" --path="$root"
    # Retain the same active plugin entrypoint and database, overwriting only fixture files.
    # Restart the disposable PHP worker to eliminate stale cached file resolution/opcodes.
    kill "$pid"
    wait "$pid" 2>/dev/null || true
    mv "$root/wp-content/plugins/blog-helper" "$PWD/.test-runtime/wordpress-old-plugin-$version"
    cp -R blog-connectors/wordpress/blog-helper "$root/wp-content/plugins/"
    php -d opcache.enable_cli=0 -S 127.0.0.1:18882 -t "$root" >> .test-runtime/wp-server.log 2>&1 &
    pid=$!
    python3 tests/integration/check-connector-version.py "$url" 2027.0.1
    php tests/integration/central-connector-compat.php auto-v2 "$url"
    CBH_UPGRADE_PHASE=after wp eval-file "$PWD/tests/integration/wp-upgrade-check.php" --path="$root"
fi
