<?php
include_once("utils/DynamicPageRoles.php");

//the places of the store a dynamic page can take (Content > Pages) - sparkstore.php and the deploy tool (the seed)
DynamicPageRoles::Register("footer_page", "Page footer", "Listed in the page footer of the store");
