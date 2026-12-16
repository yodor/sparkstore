<?php
include_once("utils/bulk/BulkAction.php");
include_once("store/beans/ProductFeedsBean.php");
include_once("store/utils/ProductListFilter.php");

/**
 * Products list > Create a feed: a feed (ProductFeedsBean) of the selected products - a fixed list; of the whole
 * list ('select all', or nothing selected - the Export / Import menu) - its filter, the feed follows the catalog.
 * Then its editor (Store > Feeds) - the name and the title.
 */
class CreateFeedAction extends BulkAction
{
    public function __construct()
    {
        parent::__construct("create_feed", tr("Create a feed"), tr("Create a feed of the selected products (%s)?"));
    }

    public function process(array $ids, DBTableBean $bean) : string
    {
        $feeds = new ProductFeedsBean();
        $row = array("feed_name" => "feed-" . bin2hex(random_bytes(4)));
        if ($this->wholeList) {
            //the filter of the list (the request of the list - its address)
            $values = ProductListFilter::Values($_GET);
            $row["filter"] = json_encode($values, JSON_UNESCAPED_UNICODE);
            $description = ProductListFilter::Describe($values);
            $row["title"] = ($description !== "") ? $description : tr("All products");
        }
        else {
            $row["products"] = implode(",", array_map("intval", $ids));
            $row["title"] = tr("Selected products (%s)", count($ids));
        }
        $feedID = $feeds->insert($row);
        //a name by its number (the random one kept it unique until now)
        $feeds->update($feedID, array("feed_name" => "feed-" . $feedID));

        $this->successURL = Module::PathURL("/store/feeds", new URL("?editID=" . $feedID))->toString();
        return tr("The feed is created - give it a name");
    }
}
