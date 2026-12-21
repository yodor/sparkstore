<?php
include_once("beans/OrderedDataBean.php");

/**
 * The addresses of the store (Content > Addresses): the contacts page lists them all with their maps; the ones marked
 * 'footer' are the contacts of the page footer (StorePageFooter). The columns working_hours and footer came with
 * sparkstore-334 - an older table gets them by itself (DBTableBean::addMissingColumns).
 */
class ContactAddressesBean extends OrderedDataBean
{
    protected string $createString = "CREATE TABLE `contact_addresses` (
 `caID` int(11) unsigned NOT NULL AUTO_INCREMENT,
 `city` varchar(255) NOT NULL DEFAULT '',
 `address` text NOT NULL DEFAULT '',
 `phone` varchar(255) DEFAULT '',
 `email` varchar(255) DEFAULT '',
 `map_url` text NOT NULL DEFAULT '',
 `working_hours` text DEFAULT NULL,
 `footer` tinyint(1) NOT NULL DEFAULT 0,
 `position` int not null default 0,
 PRIMARY KEY (`caID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8";

    public function __construct()
    {
        parent::__construct("contact_addresses");
    }

}