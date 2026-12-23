s/'to' => days::start\(\$end, \$tz\)/'to' => (new \\DateTimeImmutable('\@' . \$now))->setTimezone(\$tz)->setTime(0, 0)->modify('first day of +2 months')->getTimestamp()/;
