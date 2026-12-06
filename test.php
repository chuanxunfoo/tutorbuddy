<?php
// Disabled in production — do not expose diagnostics publicly.
http_response_code(404);
exit('Not found');
