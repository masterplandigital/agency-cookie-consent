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
	echo '<p><a href="#cookie-settings" id="footer-cookie-link">Cookie settings</a> <a href="#" class="cn-revoke-cookie" id="old-cn-link">Cookie settings (old Cookie Notice link)</a></p>';
	// Embeds, an unrecognised third-party script and an Elementor-style video widget.
	echo '<div class="wp-block-embed__wrapper"><iframe id="yt" style="max-width:100%" title="Intro video" width="560" height="315" src="https://www.youtube.com/embed/dQw4w9WgXcQ?rel=0" allowfullscreen></iframe></div>' . "\n";
	echo '<iframe id="map" style="max-width:100%" title="Our office" width="600" height="300" src="https://www.google.com/maps/embed?pb=!1m18" loading="lazy"></iframe>' . "\n";
	echo '<iframe id="vimeo" style="max-width:100%" title="Case study" width="640" height="360" data-src="https://player.vimeo.com/video/76979871" class="lazyload"></iframe>' . "\n";
	echo '<iframe id="other" title="Booking" width="300" height="200" src="https://booking.example.org/widget"></iframe>' . "\n";
	echo '<script src="https://js.hs-scripts.com/123456.js" id="hs-script-loader" async defer></script>' . "\n";
	echo '<div class="elementor-element elementor-widget elementor-widget-video" data-settings="{&quot;youtube_url&quot;:&quot;https:\\/\\/www.youtube.com\\/watch?v=abc&quot;,&quot;video_type&quot;:&quot;youtube&quot;}"><div class="elementor-video"></div></div>' . "\n";
} );

// A cookie set by "another plugin" for every visitor, for the scan to find.
add_action( 'init', function () {
	if ( ! is_admin() && ! headers_sent() && empty( $_COOKIE['fake_plugin_cookie'] ) ) {
		setcookie( 'fake_plugin_cookie', '1', 0, '/' );
	}
} );
