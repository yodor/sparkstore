<?php
include_once("forms/InputForm.php");
include_once("store/utils/feed/ProductFeed.php");
include_once("store/beans/ProductFeedsBean.php");

/**
 * A feed made in the products list (ProductFeedsBean): its name (the address /feeds/<name>.xml), its title, and the
 * fixed list of its products - empty: the products of its filter
 */
class ProductFeedInputForm extends InputForm
{
    public function __construct()
    {
        parent::__construct();

        $input = DataInputFactory::Create(InputType::TEXT, "feed_name", "Name", 1);
        $input->getRenderer()->input()?->setAttribute("pattern", ProductFeed::NAME_PATTERN);
        $this->addInput($input);

        $input = DataInputFactory::Create(InputType::TEXT, "title", "Title", 0);
        $this->addInput($input);

        $input = DataInputFactory::Create(InputType::TEXTAREA, "products", "Product IDs", 0);
        $this->addInput($input);
    }

    public function validate(): void
    {
        parent::validate();

        $name = $this->getInput("feed_name");
        if (!$name->haveError()) {
            $value = strtolower(trim((string)$name->getValue()));
            $name->setValue($value);
            if (!ProductFeed::ValidName($value)) {
                $name->setError(tr("Lower case Latin letters, digits and '-'"));
            }
            else if (in_array($value, ProductFeed::CHANNELS, true)) {
                $name->setError(tr("The name of a feed of all the products"));
            }
            else {
                $row = (new ProductFeedsBean())->getResult("feed_name", $value);
                if (is_array($row) && (int)$row["pfID"] !== $this->getEditID()) {
                    $name->setError(tr("Another feed has this name"));
                }
            }
        }

        //the ids, one way written: "12, 15, 18"
        $products = $this->getInput("products");
        $text = trim((string)$products->getValue());
        if ($text !== "" && preg_match("/[^0-9,;\\s]/", $text)) {
            $products->setError(tr("Product IDs separated by commas"));
        }
        else {
            $products->setValue(implode(", ", ProductFeedsBean::ProductIDs(array("products" => $text))));
        }
    }
}
