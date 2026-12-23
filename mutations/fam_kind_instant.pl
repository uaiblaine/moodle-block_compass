s/if \(\$time < \$now\) \{/if (strip::local_day(\$time, \$tz) < \$window['today']) {/;
