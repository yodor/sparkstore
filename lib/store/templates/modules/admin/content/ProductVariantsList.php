<?php
include_once("templates/content/BeanList.php");
include_once("store/beans/ProductVariantsBean.php");
include_once("store/forms/ProductVariantsInputForm.php");
include_once("store/forms/processors/ProductVariantsProcessor.php");
include_once("store/responders/json/VariantPriceFormResponder.php");
include_once("forms/renderers/FormRenderer.php");
include_once("components/TextComponent.php");
include_once("components/renderers/cells/ClosureCell.php");
include_once("pages/SparkPage.php");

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

        //variant price dialog
        new VariantPriceFormResponder($this->prodID);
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

        $this->processor->loadFormData($this->form);
        $this->processor->process($this->form);
        if ($this->processor->getMessage()) {
            Session::SetAlert($this->processor->getMessage());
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

        $this->cmp = $this->container;
    }

    public function tableView(): TableView
    {
        if ($this->table instanceof TableView) return $this->table;
        return parent::tableView();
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
