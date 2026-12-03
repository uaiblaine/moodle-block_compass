# Put the underline back on the strip link's hover and focus: Bootstrap's hover underline would show again.
s/(\.block_compass \.compass-strip-more:focus \{\n    color: var\(--block_compass-accent-hover\);\n    text-decoration: )none;/${1}underline;/;
