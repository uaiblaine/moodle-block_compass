s/'from' => days::start\(\$first, \$tz\)/'from' => (new \\DateTimeImmutable('\@' . \$now))->setTimezone(\$tz)->setTime(0, 0)->modify(sprintf('-%d days', \$past))->getTimestamp()/;
