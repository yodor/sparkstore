<?php
include_once("templates/content/BeanList.php");
include_once("store/beans/ProductVariantsBean.php");
include_once("store/forms/ProductVariantsInputForm.php");
include_once("store/forms/processors/ProductVariantsProcessor.php");
include_once("forms/renderers/FormRenderer.php");
include_once("components/TextComponent.php");
include_once("components/renderers/cells/ClosureCell.php");
include_once("pages/SparkPage.php");
include_once("store/utils/ProductCombinations.php");

/**
 * Variants of the product from Template::Condition() (ProductsBean):
 * the variant options form on top, the list of the resulting variants below.
 */
class ProductVariantsList extends BeanList
{
    protected int $prodID = -1;

    protected ProductVariantsInputForm $form;
    protected ProductVariantsProcessor $processor;

    /**
     * Form on top, list below - the page shows this container, tableView() still returns the list
     * @var Container
     */
    protected Container $container;

    protected ?TableView $table = null;

    public function setup(TemplateConfig $config): void
    {
        $condition = Template::Condition();
        if (is_null($condition)) throw new Exception("Product condition not set");
        $this->prodID = (int)$condition->getID();

        $bean = new ProductVariantsBean();
        $config->iterator = $bean->queryProduct($this->prodID);
        $config->listFields = array("option_name" => "Option Name", "option_value" => "Option Value", "variant_price" => "Adds to the price");

        parent::setup($config);

        $this->form = new ProductVariantsInputForm($this->prodID);
        $this->processor = new ProductVariantsProcessor($this->prodID);
    }

    public function processInput(): void
    {
        parent::processInput();

        //the amounts the values add to the price (the column of the list - the form 'VariantPrices')
        if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["variant_prices"])) {
            $this->storePrices((array)($_POST["variant_price"] ?? array()));
            header("Location: " . SparkPage::Instance()->currentURL()->toString());
            exit;
        }

        //the stock per combination (the form 'Combinations')
        if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["combinations"])) {
            $this->processCombinations();
            header("Location: " . SparkPage::Instance()->currentURL()->toString());
            exit;
        }

        //the combinations made of the options before the change of the values: made again (a new value gets its
        //combinations, a removed one loses them; the stock of the others stays)
        $combinationOptions = ProductCombinations::OptionNames(ProductCombinations::Load($this->prodID));

        $this->processor->loadFormData($this->form);
        $this->processor->process($this->form);
        if ($this->processor->getStatus() == IFormProcessor::STATUS_OK && count($combinationOptions) > 0) {
            ProductCombinations::Generate($this->prodID, $combinationOptions);
        }
        if ($this->processor->getMessage()) {
            Session::SetAlert($this->processor->getMessage());
        }
    }

    /**
     * The form of the combinations: make them of the chosen options, save their stock and codes, remove them
     */
    protected function processCombinations() : void
    {
        try {
            $action = (string)$_POST["combinations"];
            if ($action === "generate") {
                $names = array_map("strval", (array)($_POST["combination_options"] ?? array()));
                if (count($names) < 1) throw new Exception(tr("Choose the options of the combinations"));
                $count = ProductCombinations::Generate($this->prodID, $names);
                Session::SetAlert(tr("Combinations: %s", (string)$count));
            }
            else if ($action === "save") {
                ProductCombinations::Save($this->prodID, (array)($_POST["combination"] ?? array()));
                Session::SetAlert(tr("The stock is saved"));
            }
            else if ($action === "clear") {
                ProductCombinations::Clear($this->prodID);
                Session::SetAlert(tr("The combinations are removed - the stock is the product's"));
            }
        }
        catch (Exception $e) {
            Session::SetAlert($e->getMessage());
        }
    }

    public function initialize(): void
    {
        parent::initialize();
        $this->table = parent::tableView();

        $this->container = new Container(false);
        $this->container->setComponentClass("ProductVariants");

        $caption = new TextComponent(tr("Variants of this product - chosen before the purchase"));
        $caption->setComponentClass("Caption");
        $this->container->items()->append($caption);
        $this->container->items()->append(new FormRenderer($this->form));
        $this->container->items()->append($this->table);

        //the amounts: an input in each row (form='VariantPrices'), saved together
        $this->table->getColumn("variant_price")->setCellRenderer(new ClosureCell(function (array $data) {
            $value = sprintf("%0.2f", (float)($data["variant_price"] ?? 0));
            echo "<input type='number' step='0.01' class='variant_price' form='VariantPrices' name='variant_price[" . (int)$data["pvID"] . "]'"
                . " value='" . Spark::AttributeValue($value) . "' aria-label='" . Spark::AttributeValue(tr("Adds to the price")) . "'>";
        }));
        $prices = new TextComponent("", "VariantPricesForm");
        $prices->setTagName("form");
        $prices->setAttribute("id", "VariantPrices");
        $prices->setAttribute("method", "post");
        $prices->setContents("<input type='hidden' name='variant_prices' value='1'>"
            . "<p class='help'>" . Spark::AttributeValue(tr("The amount a value adds to the price of the product (XXL +2.00), 0 - none; the product page, the cart and the order add the amounts of the chosen values.")) . "</p>"
            . "<button type='submit' class='ColorButton'>" . Spark::AttributeValue(tr("Save the prices")) . "</button>");
        $this->container->items()->append($prices);

        $this->container->items()->append($this->combinationsComponent());

        $this->cmp = $this->container;
    }

    public function tableView(): TableView
    {
        if ($this->table instanceof TableView) return $this->table;
        return parent::tableView();
    }

    /**
     * The stock per combination: the options to combine, then a row for each combination - its stock and code
     */
    protected function combinationsComponent() : Component
    {
        $e = fn(string $text) : string => Spark::AttributeValue($text);
        $options = ProductCombinations::Options($this->prodID);
        $combinations = ProductCombinations::Load($this->prodID, $options);
        $chosen = ProductCombinations::OptionNames($combinations);

        $html = "<h3>" . $e(tr("Stock per combination")) . "</h3>"
            . "<p class='help'>" . $e(tr("For clothes: each size and colour with its own stock. Choose the options to combine - the product's stock becomes the sum of the combinations, the product page shows the ones not in stock, the cart takes only a combination in stock.")) . "</p>";

        $checks = "";
        foreach ($options as $name => $values) {
            if (count($values) < 1) continue;
            $checks .= "<label><input type='checkbox' name='combination_options[]' value='" . $e($name) . "'"
                . (in_array($name, $chosen, true) ? " checked" : "") . "> " . $e($name) . " (" . count($values) . ")</label> ";
        }
        if ($checks === "") {
            $html .= "<p>" . $e(tr("Choose the values of the options first")) . "</p>";
        }
        else {
            $html .= "<form method='post' class='options'>" . $checks
                . "<button type='submit' class='ColorButton' name='combinations' value='generate'>"
                . $e(count($combinations) > 0 ? tr("Make the combinations again") : tr("Make the combinations")) . "</button>"
                . (count($combinations) > 0 ? " <button type='submit' class='ColorButton' name='combinations' value='clear'"
                    . " onclick=\"return confirm(" . $e(Spark::ScriptValue(tr("Remove the combinations? The stock becomes the product's own."))) . ")\">"
                    . $e(tr("Remove the combinations")) . "</button>" : "")
                . "</form>";
        }

        if (count($combinations) > 0) {
            $rows = "";
            foreach ($combinations as $pcmID => $combination) {
                $rows .= "<tr" . (($combination["stock"] < 1) ? " class='none'" : "") . "><td>" . $e($combination["label"]) . "</td>"
                    . "<td><input type='number' min='0' step='1' name='combination[$pcmID][stock]' value='" . (int)$combination["stock"] . "'></td>"
                    . "<td><input type='text' maxlength='64' name='combination[$pcmID][sku]' value='" . $e($combination["sku"]) . "'></td></tr>";
            }
            $total = array_sum(array_map(fn(array $combination) => $combination["stock"], $combinations));
            $html .= "<form method='post' class='stock'><table><thead><tr><th>" . $e(tr("Combination")) . "</th><th>" . $e(tr("Stock Amount"))
                . "</th><th>" . $e(tr("Code (SKU / barcode)")) . "</th></tr></thead><tbody>" . $rows . "</tbody>"
                . "<tfoot><tr><td>" . $e(tr("Total")) . "</td><td>" . $total . "</td><td></td></tr></tfoot></table>"
                . "<button type='submit' class='ColorButton' name='combinations' value='save'>" . $e(tr("Save the stock")) . "</button></form>";
        }

        $cmp = new TextComponent("", "Combinations");
        $cmp->setTagName("div");
        $cmp->setContents($html);
        return $cmp;
    }

    /**
     * The amounts of the values of this product: pvID => amount ('' or 0 - none)
     * @param array<int|string, mixed> $prices
     */
    protected function storePrices(array $prices) : void
    {
        $bean = new ProductVariantsBean();
        $changed = 0;
        try {
            foreach ($prices as $pvID => $price) {
                $price = str_replace(",", ".", trim((string)$price));
                if ($price === "") $price = "0";
                if (!is_numeric($price)) throw new Exception(tr("Incorrect amount: %s", $price));
                $row = $bean->getByID((int)$pvID, "prodID", "variant_price");
                if ((int)$row["prodID"] !== $this->prodID) continue;
                if (round((float)$row["variant_price"], 2) === round((float)$price, 2)) continue;
                $bean->update((int)$pvID, array("variant_price" => round((float)$price, 2)));
                $changed++;
            }
            Session::SetAlert(tr("Prices saved: %s", (string)$changed));
        }
        catch (Exception $e) {
            Session::SetAlert($e->getMessage());
        }
    }

    /**
     * Variants are created from the options form - no "Add"
     */
    public function fillPageActions(ActionCollection $collection): void
    {
    }

    protected function initItemActions(ActionCollection $act): void
    {
        $gallery = TemplateBeanContent::CreateAction("Photo Gallery", tr("Photo Gallery"), "gallery/");
        $gallery->getURL()->add(new DataParameter("pvID"));
        $act->append($gallery);
    }

    protected function getContentTitle(): string
    {
        return tr("Product Variants");
    }
}
