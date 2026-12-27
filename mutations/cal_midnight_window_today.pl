s/'todaystart' => days::start\(\$today, \$tz\)/'todaystart' => (new \\DateTimeImmutable('\@' . \$now))->setTimezone(\$tz)->setTime(0, 0)->getTimestamp()/;
