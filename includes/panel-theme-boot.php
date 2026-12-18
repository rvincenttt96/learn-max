<?php
/**
 * FOUC-safe Learn Max edu theme boot (dark / light).
 * Include once in <head>, immediately after charset/viewport.
 */
?>
<meta name="color-scheme" content="dark">
<meta name="theme-color" content="#000000" id="lm-theme-color">
<script>
(function () {
  try {
    var key = 'lm-edu-color-scheme';
    var v = localStorage.getItem(key);
    if (v !== 'light' && v !== 'dark') v = 'dark';
    var meta = document.querySelector('meta[name="color-scheme"]');
    if (meta) meta.content = v;
    document.documentElement.setAttribute('data-theme', v);
    document.documentElement.style.colorScheme = v;
    var tc = document.getElementById('lm-theme-color');
    if (tc) tc.content = v === 'light' ? '#f5f5f7' : '#000000';
  } catch (e) {
    document.documentElement.setAttribute('data-theme', 'dark');
  }
})();
</script>
