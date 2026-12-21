<?php
include_once("store/utils/CreditPaymentButton.php");

/**
 * The buttons a plugin adds to the product page (the side pane, after the store's own: query, notify, phone, fast
 * order, buy) - the credit buttons (sparkplugins: unicredit, tbi). A plugin registers its button in its
 * templates/init.php:
 *
 *   ProductButtons::Register("unicredit", UniCreditPaymentButton::class, 100);
 *
 * DetailsSidePane makes one of each for the product (a CreditPaymentButton: isEnabled() - its account set,
 * renderButton()), in the order of their positions; a site turns one off with DetailsSidePane::setPaymentEnabled().
 */
class ProductButtons
{
    /**
     * @var array<string, array{class: string, position: int}>
     */
    protected static array $buttons = array();

    private function __construct()
    {
    }

    /**
     * @param string $id the button's name (setPaymentEnabled)
     * @param string $class a CreditPaymentButton class (included by the caller)
     * @param int $position the order among the registered buttons - smaller first
     * @throws Exception not a CreditPaymentButton
     */
    public static function Register(string $id, string $class, int $position = 100) : void
    {
        if (!is_subclass_of($class, CreditPaymentButton::class)) throw new Exception("ProductButtons: '$class' is not a CreditPaymentButton");
        ProductButtons::$buttons[$id] = array("class" => $class, "position" => $position);
    }

    /**
     * The registered buttons in their order: id => class
     * @return array<string, string>
     */
    public static function All() : array
    {
        $buttons = ProductButtons::$buttons;
        uasort($buttons, fn(array $a, array $b) => $a["position"] <=> $b["position"]);
        return array_map(fn(array $button) => $button["class"], $buttons);
    }

    /**
     * The button '$id' for the product '$item' - null when it is not registered
     */
    public static function Create(string $id, SellableItem $item) : ?CreditPaymentButton
    {
        $class = ProductButtons::$buttons[$id]["class"] ?? "";
        return ($class === "") ? null : new $class($item);
    }
}
