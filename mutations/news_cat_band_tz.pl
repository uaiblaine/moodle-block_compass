s/(new \\DateTimeImmutable\('\@' \. \$now\)\))->setTimezone\(\$tz\)->format\('Y-m-d'\)/$1->setTimezone(new \\DateTimeZone('UTC'))->format('Y-m-d')/;
