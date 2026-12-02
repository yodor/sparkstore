<?php
include_once("responders/RequestController.php");
include_once("store/utils/url/ProductListURL.php");

/**
 * The page the cart's 'Continue shopping' goes back to - the last product list or home page the visitor saw.
 * Only page requests are remembered: a background (responder/JSON) request to the same address, like the home
 * page tapes loading, runs the same content but must not replace it with its own address.
 */
class ShoppingList
{
    const string KEY = "shopping.list";

    /**
     * Remember $url as the shopping list page - only for a page request and only with an active session
     * @param string $url
     * @return void
     */
    public static function Remember(string $url) : void
    {
        if (!ShoppingList::IsPageAddress($url)) return;
        if (RequestController::isResponderRequest() || Spark::isJSONRequest()) return;
        Session::SetIfActive(ShoppingList::KEY, $url);
    }

    /**
     * @return bool true if a shopping list page is remembered
     */
    public static function Contains() : bool
    {
        return Session::Contains(ShoppingList::KEY);
    }

    /**
     * @return string The remembered page, or the products list if none (or one saved before this check existed)
     */
    public static function URL() : string
    {
        $url = (string)Session::Get(ShoppingList::KEY, "");
        if (!ShoppingList::IsPageAddress($url)) $url = (new ProductListURL())->toString();
        return $url;
    }

    /**
     * @param string $url
     * @return bool false for an empty address or one carrying a responder command
     */
    protected static function IsPageAddress(string $url) : bool
    {
        if ($url === "") return false;
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        return !isset($query[RequestResponder::KEY_COMMAND]);
    }
}
