s/\(new \\DateTimeImmutable\(\$date \. ' 00:00:00', \$tz\)\)/(new \\DateTimeImmutable(\$date . ' 12:00:00', \$tz))->setTime(0, 0)/;
