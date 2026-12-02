#!/bin/bash
# Uhekordne: modellide uletoomine sasipeaakadeemia.ee -> aeg.sasipea.ee
cd /home/np6628 || exit 1
[ -f /home/np6628/sam-import.log ] && exit 0
PHP=/usr/local/bin/php
{
  date
  $PHP -q wp-cli.phar --skip-themes --path=/home/np6628/public_html/sasipeaakadeemia eval-file /home/np6628/sam-export.php
  $PHP -q wp-cli.phar --skip-themes --path=/home/np6628/aeg.sasipea.ee eval-file /home/np6628/sam-import.php
  date
} > /home/np6628/sam-import.log 2>&1
