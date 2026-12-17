<?php
include_once("storage/SparkFile.php");
include_once("utils/url/URL.php");

/**
 * The logo of the store: the one uploaded in the admin (Content > Logo - CACHE_PATH/logo), else the store default
 * (StoreConfig::LOGO_PATH / LOGO_NAME). Its address /logo carries the version of the file, so a new logo (an upload,
 * a new default of the store layer) is a new address - browsers and the CDN do not keep the old one.
 */
class StoreLogo
{
    /**
     * The file shown: the upload, else the default
     */
    public static function File() : SparkFile
    {
        $upload = new SparkFile();
        $upload->setFilename("logo");
        $upload->setPath(Spark::Get(Config::CACHE_PATH));
        if ($upload->exists()) return $upload;

        $origin = new SparkFile();
        $origin->setFilename(Spark::Get(StoreConfig::LOGO_NAME));
        $origin->setPath(Spark::Get(StoreConfig::LOGO_PATH));
        return $origin;
    }

    /**
     * The address of the logo with its version: LOCAL/logo?v=<file time>
     */
    public static function URL() : URL
    {
        $url = new URL(Spark::Get(Config::LOCAL) . "/logo");
        $url->setVersion(StoreLogo::File());
        return $url;
    }
}
