#!/bin/bash
cd /home/np6628 || exit 1
[ -f /home/np6628/sam-vorm.log ] && exit 0
{
  date
  /usr/local/bin/php -q wp-cli.phar --path=/home/np6628/public_html/sasipeaakadeemia eval-file /home/np6628/vorm-nupuks.php
  date
} > /home/np6628/sam-vorm.log 2>&1
