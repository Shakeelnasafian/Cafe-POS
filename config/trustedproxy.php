<?php

// Behind a web server that handles https, its forwarded address and https flag must be believed.
// Only set this when the app cannot be reached except through that web server.
return ['proxies' => env('TRUSTED_PROXIES')];
