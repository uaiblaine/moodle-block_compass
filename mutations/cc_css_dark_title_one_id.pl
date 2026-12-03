# Drop #page from the card title's dark rest rule: (1,7,2) loses to core's underline of 2026-12-03, (1,8,1).
s/^(body\[data-bs-theme="dark"\]) #page (#region-main \.block_compass \.compass-card\.card a\.compass-card-link\[href\]:not\(\.btn\),\n\[data-bs-theme="dark"\] body) #page (#region-main)/$1 $2 $3/m;
