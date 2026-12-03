# Underline Clear all at rest again: D176 takes it off.
s/(    font-weight: 600;\n)    text-decoration: none;(\n\}\n\n\/\* "Clear all" is the Design System)/$1    text-decoration: underline;$2/;
