<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../inc/reference.php';
if(is_file(__DIR__.'/../data/reference-v2.sqlite'))rankifyRefDb();
