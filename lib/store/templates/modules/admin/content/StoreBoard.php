<?php
include_once("templates/TemplateContent.php");
include_once("components/Container.php");
include_once("components/TextComponent.php");
include_once("pages/SparkPage.php");
include_once("input/validators/SingleScriptValidator.php");

/**
 * A page of cards of the store admin (the options, the classes, the filters - the look of the variants page,
 * StoreCards in AdminTemplatePageBase.css): the HTML of html(), small POST forms whose button carries
 * 'op' = "<action>:<id>:<more>" - action() does it, the page answers with its address again (no form to post twice),
 * a message or the error as the alert.
 */
abstract class StoreBoard extends TemplateContent
{
    /**
     * The HTML of the page (escaped by E())
     */
    abstract protected function html() : string;

    /**
     * Do '$action' with its arguments ("add_value:12" - action "add_value", args ["12"]); the message of the alert
     * @param string[] $args
     * @throws Exception
     */
    abstract protected function action(string $action, array $args) : string;

    public function processInput(): void
    {
        parent::processInput();
        if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST" || !isset($_POST["op"])) return;
        $parts = explode(":", (string)$_POST["op"]);
        $action = array_shift($parts);
        try {
            $message = $this->action($action, $parts);
            if ($message !== "") Session::SetAlert($message);
        }
        catch (Exception $e) {
            Session::SetAlert($e->getMessage());
        }
        $url = SparkPage::Instance()->currentURL()->toString();
        $anchor = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_POST["anchor"] ?? ""));
        header("Location: " . $url . (($anchor !== "") ? "#" . $anchor : ""));
        exit;
    }

    public function initialize(): void
    {
        $container = new Container(false);
        $container->setComponentClass("StoreCards " . get_class($this));
        $text = new TextComponent("", "Board");
        $text->setTagName("div");
        $text->setContents($this->html());
        $container->items()->append($text);
        $this->cmp = $container;
    }

    protected static function E(string $text) : string
    {
        return Spark::AttributeValue($text);
    }

    /**
     * A form posting to this page - '$anchor' brings the page back to the card
     */
    protected static function Form(string $contents, string $anchor = "", string $class = "inline") : string
    {
        return "<form method='post' class='" . self::E($class) . "'>" . (($anchor !== "") ? "<input type='hidden' name='anchor' value='" . self::E($anchor) . "'>" : "")
            . $contents . "</form>";
    }

    /**
     * A button doing '$op' - '$confirm': the question asked first
     */
    /**
     * A small remove button of a tag: a cross drawn as SVG (a font's '×' looked like '/' in some fonts)
     */
    protected static function RemoveButton(string $op, string $confirm, string $aria) : string
    {
        $cross = "<svg viewBox='0 0 10 10' width='10' height='10' aria-hidden='true' focusable='false'>"
            . "<path d='M1.5 1.5 8.5 8.5M8.5 1.5 1.5 8.5' stroke='currentColor' stroke-width='1.6' stroke-linecap='round'/></svg>";
        return "<button type='submit' name='op' value='" . self::E($op) . "' class='remove'"
            . " aria-label='" . self::E($aria) . "' title='" . self::E($aria) . "'"
            . (($confirm !== "") ? " onclick=\"return confirm(" . self::E(Spark::ScriptValue($confirm)) . ")\"" : "")
            . ">" . $cross . "</button>";
    }

    protected static function Button(string $op, string $label, string $class = "ColorButton", string $confirm = "", string $aria = "") : string
    {
        return "<button type='submit' name='op' value='" . self::E($op) . "' class='" . self::E($class) . "'"
            . (($aria !== "") ? " aria-label='" . self::E($aria) . "' title='" . self::E($aria) . "'" : "")
            . (($confirm !== "") ? " onclick=\"return confirm(" . self::E(Spark::ScriptValue($confirm)) . ")\"" : "")
            . ">" . self::E($label) . "</button>";
    }

    /**
     * A name typed in a form (trimmed, at most '$length' characters) - an exception when empty or when a word mixes
     * Latin and Cyrillic letters
     */
    protected static function Name(string $key, int $length = 255) : string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string)($_POST[$key] ?? "")));
        if ($name === "") throw new Exception(tr("Type a name"));
        SingleScriptValidator::Check($name);
        return mb_substr($name, 0, $length);
    }
}
