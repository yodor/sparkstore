<?php
//the product feed of a shopping channel - /feeds/google.xml, /feeds/facebook.xml (main init.php maps them here):
//ProductFeed, the channel by the name of the file
include_once("store/utils/feed/ProductFeed.php");

$channel = basename((string)parse_url((string)($_SERVER["REQUEST_URI"] ?? ""), PHP_URL_PATH), ".xml");
if (!in_array($channel, ProductFeed::CHANNELS, true)) {
    http_response_code(404);
    return;
}
(new ProductFeed($channel))->send();
