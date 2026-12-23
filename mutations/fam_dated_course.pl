s/(function course_dated\(.*?\{\n)        course_meta::delete\(\(int\) \$event->objectid\);\n/$1/s;
