<?php

// The API is called with a token, not a browser cookie, so the browser CSRF check does not apply to it.
return [
    'muse_connector\/api\/.+',
];
