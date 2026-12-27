/**
 * Pure helpers for tier 3: text normalisation, matching and relative time.
 *
 * No DOM access, so every function is testable in isolation and the components
 * stay about rendering.
 *
 * normalise() and matches() have a PHP twin, classes/local/matcher.php, and the two must
 * stay equal step for step: full mode filters here and paged mode filters there, and the
 * same query must find the same courses whichever side answers. The query/name pairs of
 * block_compass_generator::search_pairs() define the rule; matcher_test and explore_test
 * run them against the PHP side only, as no test executes this file, so check a change
 * here against those pairs.
 *
 * The steps are, in order: NFD, strip the combining marks U+0300-U+036F,
 * lower-case, trim. Not core_text::specialtoascii(), which also folds o-slash,
 * eszett and ae - characters NFD leaves alone, so a query for "strom" must not
 * find "Strøm".
 *
 * @module     block_compass/filter
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const p=e=>String(e||"").normalize("NFD").replace(/[\u0300-\u036f]/g,"").toLowerCase().trim(),i=e=>p(e).split(/\s+/).filter(Boolean),l=(e,n)=>n.every(t=>e.includes(t)),x=(e,n)=>l(e,i(n)),h=(e,n,t)=>{const o=e-n,r=[["year",31536e3],["month",2592e3],["week",604800],["day",86400],["hour",3600],["minute",60]],s=new Intl.RelativeTimeFormat(t||"en",{numeric:"auto"});for(const[c,a]of r)if(Math.abs(o)>=a)return s.format(Math.round(o/a),c);return s.format(0,"second")},b=e=>!e.pend&&(e.sched===void 0||e.sched===!1)&&e.lock===void 0,u=(e,n)=>e==="new"?n.new:e==="favourites"?n.fav&&b(n):e==="pending"?n.pend:e==="scheduled"?n.sched:e==="programs"?n.prog:!0,g=(e,n)=>!e||u("favourites",n),m=(e,n)=>{for(let t=0;t+1<e.length;t+=2)if(e[t]===n)return e[t+1];return null},d=(e,n,t)=>f(e,n,Object.entries(t)),f=(e,n,t)=>t.every(([o,r])=>m(e,n.indexOf(o))===r),v=(e,n,t,o=i(n.query))=>u(n.scope,e)&&g(n.star,e)&&d(e.cf,t,n.selection)&&(n.query===""||l(e.name,o));export{l as holdsWords,b as isEnrolled,x as matches,p as normalise,u as passesChip,v as passesCriteria,f as passesPairs,d as passesSelection,g as passesStar,h as relativeTime,m as valueOf,i as wordsOf};
