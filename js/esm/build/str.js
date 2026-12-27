var o=(t,r)=>(t||"").split("{$a}").join(r),s=(t,r,n,i=String(n))=>o(n===1&&t[`${r}_one`]?t[`${r}_one`]:t[r],i),g=(t,r)=>(r==="transport"?t.connectionlost:t.loaderror)||"",c=(t,r)=>Object.entries(r).reduce((n,[i,e])=>n.split(`{$a->${i}}`).join(e),t||"");export{g as failureText,o as fill,s as fillCount,c as fillObject};
/**
 * Substituting into a language string that carries a placeholder.
 *
 * There is no core/str for ESM, so strings reach the client already translated,
 * placeholder and all: get_string() was called in PHP with no $a, and what arrives
 * still reads "{$a} courses". Only the client knows the number.
 *
 * @module     block_compass/str
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
//# sourceMappingURL=str.js.map
