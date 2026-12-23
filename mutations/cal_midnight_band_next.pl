s/'midnight' => days::start\(days::move\(\$today, '\+1 day'\), \$tz\)/'midnight' => (new \\DateTimeImmutable('\@' . \$now))->setTimezone(\$tz)->setTime(0, 0)->modify('+1 day')->getTimestamp()/;
