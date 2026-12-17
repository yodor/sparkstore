<?php
//the logo of the main module (/logo): the admin upload (CACHE_PATH/logo) or the store default (StoreLogo)
include_once("store/utils/StoreLogo.php");
include_once("storage/SparkHTTPResponse.php");

$response = new SparkHTTPResponse();
$response->sendFile(StoreLogo::File());
exit;
