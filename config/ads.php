<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Google AdSense
    |--------------------------------------------------------------------------
    |
    | The publisher ID and the ad unit slot IDs. Values saved in Admin ->
    | Settings -> AdSense override these defaults. The ad unit slots can be
    | changed or removed at any time from the admin panel.
    |
    */

    'publisher_id' => env('ADSENSE_PUBLISHER_ID', 'pub-9354746037074515'),

    // Display ads (responsive banner) for home, hosting, domains and help pages.
    'slot_banner' => env('ADSENSE_SLOT_BANNER', '3767231757'),

    // In-article ads inside help articles.
    'slot_in_article' => env('ADSENSE_SLOT_IN_ARTICLE', '2262578391'),

    // Multiplex ads (content recommendations) at the end of articles and FAQ.
    'slot_multiplex' => env('ADSENSE_SLOT_MULTIPLEX', '9243541833'),

];
