#!/bin/sh
# Release packager: produces dist/temacms-<version>.zip and dist/temacms-<version>-guncelleme.zip
cd "$(dirname "$0")" && exec php build.php "$@"
