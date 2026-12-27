s/\(e\.timestart >= :sfrom OR e\.timestart \+ e\.timeduration > :sfrom2\)/e.timestart >= :sfrom AND :sfrom2 > 0/;
