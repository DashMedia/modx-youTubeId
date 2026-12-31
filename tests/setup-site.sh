#!/usr/bin/env bash
# Installs a blank MODX site for testing: setup-site.sh <folder> <database>
set -euo pipefail
site=$1; database=$2; version=${MODX_VERSION:-2.8.10-pl}

mkdir -p "$site"
curl -fsSL --retry 3 -o "$site.zip" "https://modx.com/download/direct?id=modx-$version.zip"
unzip -q "$site.zip" -d "$site.tmp"
mv "$site.tmp/modx-$version"/* "$site/"
rm -rf "$site.tmp" "$site.zip"

mysql -h127.0.0.1 -uroot -proot -e "CREATE DATABASE $database CHARACTER SET utf8 COLLATE utf8_general_ci"
cat > "$site/setup/config.xml" <<XML
<modx>
  <database_type>mysql</database_type><database_server>127.0.0.1</database_server>
  <database>$database</database><database_user>root</database_user><database_password>root</database_password>
  <database_connection_charset>utf8</database_connection_charset><database_charset>utf8</database_charset>
  <database_collation>utf8_general_ci</database_collation><table_prefix>modx_</table_prefix>
  <https_port>443</https_port><http_host>localhost:8080</http_host><cache_disabled>0</cache_disabled>
  <inplace>1</inplace><unpacked>0</unpacked><language>en</language>
  <cmsadmin>tester</cmsadmin><cmspassword>test-only-password</cmspassword><cmsadminemail>tester@example.test</cmsadminemail>
  <core_path>$site/core/</core_path>
  <context_mgr_path>$site/manager/</context_mgr_path><context_mgr_url>/manager/</context_mgr_url>
  <context_connectors_path>$site/connectors/</context_connectors_path><context_connectors_url>/connectors/</context_connectors_url>
  <context_web_path>$site/</context_web_path><context_web_url>/</context_web_url>
  <remove_setup_directory>1</remove_setup_directory>
</modx>
XML
(cd "$site/setup" && php index.php --installmode=new --config="$site/setup/config.xml")
rm -rf "$site/setup"
test -f "$site/config.core.php"
