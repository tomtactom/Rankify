<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
fwrite(STDERR,"Demo generation disabled. Use isolated test fixtures, never the production reference database.\n");
exit(1);
