<?php
// AUTO-GENERATED FILE. DO NOT EDIT MANUALLY.
// Regenerated from admin script manager.

return array (
  'header' => 
  array (
    0 => 
    array (
      'id' => 8,
      'script_name' => 'Microsoft Clarity',
      'script_type' => 'analytics',
      'page_scope' => 'all',
      'target_paths' => '',
      'script_code' => '<script type="text/javascript">
(function(c, l, a, r, i, t, y) {
    c[a] = c[a] || function() {
        (c[a].q = c[a].q || []).push(arguments)
    };
    t = l.createElement(r);
    t.async = 1;
    t.src = "https://www.clarity.ms/tag/" + i;
    y = l.getElementsByTagName(r)[0];
    y.parentNode.insertBefore(t, y);
})(window, document, "clarity", "script", "uifz29y1jv");
</script>',
    ),
    1 => 
    array (
      'id' => 7,
      'script_name' => 'GTM Head',
      'script_type' => 'analytics',
      'page_scope' => 'all',
      'target_paths' => '',
      'script_code' => '<script>
(function(w, d, s, l, i) {
    w[l] = w[l] || [];
    w[l].push({
        \'gtm.start\': new Date().getTime(),
        event: \'gtm.js\'
    });
    var f = d.getElementsByTagName(s)[0],
        j = d.createElement(s),
        dl = l != \'dataLayer\' ? \'&l=\' + l : \'\';
    j.async = true;
    j.src = \'https://www.googletagmanager.com/gtm.js?id=\' + i + dl;
    f.parentNode.insertBefore(j, f);
})(window, document, \'script\', \'dataLayer\', \'GTM-TBB9SSL2\');
</script>',
    ),
    2 => 
    array (
      'id' => 6,
      'script_name' => 'Google Analytics Init',
      'script_type' => 'analytics',
      'page_scope' => 'all',
      'target_paths' => '',
      'script_code' => '<script>
window.dataLayer = window.dataLayer || [];
function gtag() {
    dataLayer.push(arguments);
}
gtag(\'js\', new Date());
gtag(\'config\', \'G-D53XK5J8HB\');
</script>',
    ),
    3 => 
    array (
      'id' => 5,
      'script_name' => 'Google Analytics Loader',
      'script_type' => 'analytics',
      'page_scope' => 'all',
      'target_paths' => '',
      'script_code' => '<script async src="https://www.googletagmanager.com/gtag/js?id=G-D53XK5J8HB"></script>',
    ),
    4 => 
    array (
      'id' => 4,
      'script_name' => 'Google Site Verification',
      'script_type' => 'custom',
      'page_scope' => 'all',
      'target_paths' => '',
      'script_code' => '<meta name="google-site-verification" content="coVfnGHUhtFdf3uKhorqeMRCcV9QpazDWD7Z4bhx__M" />',
    ),
  ),
  'footer' => 
  array (
    0 => 
    array (
      'id' => 10,
      'script_name' => 'Enquiry Bot',
      'script_type' => 'custom',
      'page_scope' => 'all',
      'target_paths' => '',
      'script_code' => '<!-- Old EnquiryBot Disabled -->
      <script src="/mb/chat-widget.js?v=3" async></script>',
    ),
    1 => 
    array (
      'id' => 9,
      'script_name' => 'GTM NoScript',
      'script_type' => 'analytics',
      'page_scope' => 'all',
      'target_paths' => '',
      'script_code' => '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-TBB9SSL2" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>',
    ),
  ),
);
