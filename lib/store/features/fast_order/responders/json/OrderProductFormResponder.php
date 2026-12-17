<?php
include_once("utils/script/Marketing.php");
include_once("store/objects/data/GTMItems.php");
include_once("responders/json/JSONFormResponder.php");
include_once("store/utils/SellableItem.php");
include_once("store/features/fast_order/forms/FastOrderProductForm.php");
include_once("store/features/fast_order/mailers/FastOrderAdminMailer.php");

class OrderProductFormResponder extends JSONFormResponder
{

    /**
     * @var SellableItem
     */
    protected SellableItem $sellable;

    public function __construct(SellableItem $sellable)
    {
        parent::__construct();
        $this->sellable = $sellable;
    }

    protected function createForm(): InputForm
    {
        return new FastOrderProductForm();
    }

    public function _render(JSONResponse $resp): void
    {
        //echo "<pre>".print_r($_REQUEST, true)."</pre>";
        parent::_render($resp);
    }

    protected function onProcessSuccess(JSONResponse $resp): void
    {
        parent::onProcessSuccess($resp);

        //check posted variant
        $option_names = $this->sellable->getVariantNames();

        if (count($option_names)>0) {
            if (!isset($_REQUEST["variant"])) throw new Exception("Variant data not passed");
            $variant = Spark::SanitizeInput($_REQUEST["variant"]);

            foreach ($variant as $idx=>$pair) {
                list($option_name, $option_value) = explode(":", $pair);
                $option_name = Spark::SanitizeInput($option_name);
                $option_value = Spark::SanitizeInput($option_value);

                if (!$this->sellable->haveVariant($option_name)) throw new Exception("Incorrect variant name received");
                $vitem = $this->sellable->getVariant($option_name);
                if (!$vitem->haveParameter($option_value)) throw new Exception("Incorrect variant parameter received");
                $vitem->setSelected($option_value);
            }
            //the stock per combination: the chosen one in stock
            if (count($this->sellable->getCombinations()) > 0) {
                $combination = $this->sellable->selectedCombination();
                if (is_null($combination) || $combination["stock"] < 1) throw new Exception(tr("This combination is not in stock"));
            }
        }

        $mailer = new FastOrderAdminMailer($this->form, $this->sellable);
        //the order is only this mail - the client must know when it did not go out
        if (!$mailer->send()) {
            throw new Exception(tr("The order was not sent. Please try again later or call us."));
        }

        $resp->message = tr("Your order was accepted");

        //GA4 generate_lead (a fast order is an order by mail - not a purchase), and the Ads conversion when set
        $lead = GTMItems::Event("generate_lead", array(GTMItems::Item($this->sellable)), $this->sellable->getPriceInfo()->getSellPrice(), array("lead_type" => "fast_order"));
        $resp->gtm = array($lead);
        $conversion = Marketing::Conversion(GTMConvParam::FAST_ORDER);
        if ($conversion) $resp->gtm[] = $conversion;

    }
}