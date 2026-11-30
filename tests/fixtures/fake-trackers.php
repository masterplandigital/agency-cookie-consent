<?php
// Test-only: simulate tracking code already on a client site (theme, Rank Math, pixel plugins).
add_action( 'wp_head', function () {
	echo '<link rel="dns-prefetch" href="//www.googletagmanager.com">' . "\n";
	// Rank Math / Site Kit style GA4.
	echo '<script src="https://www.googletagmanager.com/gtag/js?id=G-TEST12345" id="google_gtagjs-js" async></script>' . "\n";
	echo "<script id=\"google_gtagjs-js-after\">\nwindow.dataLayer = window.dataLayer || [];function gtag(){dataLayer.push(arguments);}\ngtag('js', new Date());\ngtag('config', 'G-TEST12345');\n</script>\n";
	// GTM container snippet.
	echo "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','GTM-TEST1');</script>\n";
	// JSON-LD must be left alone.
	echo '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Organization","name":"Test"}</script>' . "\n";
	// Ordinary site script must be left alone.
	echo "<script>window.siteScriptRan = true;</script>\n";
}, 20 );

add_action( 'wp_footer', function () {
	// Meta Pixel as pasted by most plugins.
	echo "<script>\n!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window, document,'script','https://connect.facebook.net/en_US/fbevents.js');\nfbq('init', '1234567890');\nfbq('track', 'PageView');\n</script>\n";
	echo '<noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id=1234567890&ev=PageView&noscript=1"/></noscript>' . "\n";
	echo '<p><a href="#cookie-settings" id="footer-cookie-link">Cookie settings</a></p>';
} );
