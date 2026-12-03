# Take "Show more" out of the lists (rest and state): a link button the enumeration finds would be left underlined.
s/^#page-wrapper #page \.block_compass \.compass-showmore,\n//m;
s/^#page-wrapper #page \.block_compass \.compass-showmore:hover,\n#page-wrapper #page \.block_compass \.compass-showmore:focus,\n//m;
