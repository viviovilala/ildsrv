#!/bin/sh
set -eu

mkdir -p /scratch/project /scratch/sessions /scratch/assets/frontend /scratch/assets/backend
cp -R /opt/project/. /scratch/project/
cd /scratch/project

write_config() {
    destination="$1"
    source="$2"
    mkdir -p "$(dirname "$destination")"
    cp "$source" "$destination"
}

write_config common/config/test-local.php testing/config/common-test-config.php
write_config common/config/main-local.php testing/config/common-main-config.php
write_config common/config/params-local.php testing/config/empty-params.php
write_config frontend/config/params-local.php testing/config/empty-params.php
write_config backend/config/params-local.php testing/config/empty-params.php
write_config console/config/params-local.php testing/config/empty-params.php
write_config frontend/config/test-local.php testing/config/frontend-test-config.php
write_config backend/config/test-local.php testing/config/backend-test-config.php
write_config console/config/main-local.php testing/config/console-main-config.php

exec "$@"
