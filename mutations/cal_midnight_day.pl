s/days::start\(days::move\(\$date, '\+1 day'\), \$tz\)/(new \\DateTimeImmutable(\$date . ' 00:00:00', \$tz))->modify('+1 day')->getTimestamp()/;
