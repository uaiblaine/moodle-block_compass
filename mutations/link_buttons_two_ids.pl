# Drop the Up next link's two-id selector from the rest list: it is underlined again in dark mode, where core outweighs a bare class.
s/^#page-wrapper #page \.block_compass \.compass-linkbtn,\n/.block_compass .compass-linkbtn,\n/m;
