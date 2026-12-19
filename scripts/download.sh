#!/bin/sh
set -eu

wp=${1:?Supply the WordPress version}
wc=${2:?Supply the WooCommerce version}
target=${3:?Supply a new archive directory}
case "$wp" in 7.1.5|7.2) ;; *) echo 'Unsupported WordPress release.' >&2; exit 1 ;; esac
case "$wc" in 11.3.2|11.4.1) ;; *) echo 'Unsupported WooCommerce release.' >&2; exit 1 ;; esac

mkdir "$target"
fetch_wordpress_archive() {
    curl --proto '=https' --proto-redir '=https' --fail --location --silent --show-error \
        --max-time 180 "https://downloads.wordpress.org/$1" -o "$target/$2"
}

fetch_wordpress_archive "release/wordpress-$wp.zip" "wordpress.$wp.zip"
fetch_wordpress_archive "plugin/woocommerce.$wc.zip" "woocommerce.$wc.zip"
fetch_wordpress_archive "plugin/sqlite-database-integration.3.2.1.zip" "sqlite-database-integration.3.2.1.zip"
echo 'Archives downloaded. The consumer verifies pinned SHA-256 values before extraction.'
