<?php
//a product feed - /feeds/<name>.xml (main init.php maps them here, the name as 'feed'): google, facebook - all the
//products on sale; another name - a feed made in the products list (ProductFeedsBean)
include_once("store/utils/feed/ProductFeed.php");

$name = strtolower((string)($_GET["feed"] ?? ""));
try {
    $feed = new ProductFeed($name);
}
catch (Exception $e) {
    Debug::ErrorLog("Feed '$name': " . $e->getMessage());
    http_response_code(404);
    return;
}
$feed->send();
