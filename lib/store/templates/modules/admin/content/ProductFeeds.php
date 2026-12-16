<?php
include_once("templates/content/BeanList.php");
include_once("components/ClosureComponent.php");
include_once("components/renderers/cells/TableCell.php");
include_once("components/renderers/cells/DateCell.php");
include_once("store/utils/feed/ProductFeed.php");
include_once("store/beans/ProductFeedsBean.php");
include_once("store/utils/ProductsListQuery.php");
include_once("components/KeywordSearch.php");

/**
 * Admin > Store > Feeds: the addresses of the product feeds (ProductFeed) to give to the shopping channels once -
 * they fetch the feed on their own schedule. Above: the feeds of all the products on sale (google, facebook); the
 * list: the feeds made in the products list (Export / Import > Create a feed) - a fixed list of products, or a
 * filter of the list (the feed follows the catalog).
 */
class ProductFeeds extends BeanList
{
    public function __construct()
    {
        parent::__construct();
        $this->setBean(new ProductFeedsBean());
        $this->fields = array("feed_name" => "Name", "title" => "Title", "products" => "Products",
                              "count" => "In the feed", "address" => "Address", "date_created" => "Created");
        $query = $this->bean->query("pfID", "feed_name", "title", "filter", "products", "date_created");
        //the columns filled by the cells
        $query->stmt->alias("''", "count");
        $query->stmt->alias("''", "address");
        $this->setIterator($query);
        //made in the products list
        $this->setAddEnabled(false);
    }

    public function initialize(): void
    {
        parent::initialize();
        $view = $this->tableView();
        $view->getCaptionComponent()->items()->append(new ClosureComponent(function () {
            $this->renderChannels();
        }, false));

        $text = fn(string $value) => htmlspecialchars($value, ENT_QUOTES);

        //the products: a fixed list, or the filter (a link to it in the products list)
        $view->getColumn("products")->setCellRenderer(new class($text) extends TableCell {
            public function __construct(protected Closure $text) { parent::__construct(); }
            public function setData(array $data) : void
            {
                parent::setData($data);
                $text = $this->text;
                $ids = ProductFeedsBean::ProductIDs($data);
                if (count($ids) > 0) {
                    $this->setContents($text(tr("Fixed list: %s", count($ids))));
                    return;
                }
                $values = ProductFeedsBean::FilterValues($data);
                $description = ProductsListQuery::Describe($values);
                if ($description === "") {
                    $this->setContents($text(tr("All products")));
                    return;
                }
                $url = Module::PathURL("/store/products", new URL("?" . http_build_query($values + array(KeywordSearch::SUBMIT_KEY => KeywordSearch::ACTION_SEARCH))));
                $this->setContents($text(tr("Filter")) . ": <a href='" . $text($url->toString()) . "'>" . $text($description) . "</a>");
            }
        });

        $view->getColumn("count")->setCellRenderer(new class extends TableCell {
            public function setData(array $data) : void
            {
                parent::setData($data);
                $this->setContents((string)(new ProductFeed((string)$data["feed_name"]))->count());
            }
        });

        $view->getColumn("address")->setCellRenderer(new class($text) extends TableCell {
            public function __construct(protected Closure $text) { parent::__construct(); }
            public function setData(array $data) : void
            {
                parent::setData($data);
                $text = $this->text;
                $url = ProductFeed::FeedURL((string)$data["feed_name"]);
                $this->setContents("<div class='address'><input type='text' readonly value='" . $text($url) . "' aria-label='" . $text(tr("Address")) . "'>"
                    . "<button type='button' class='copy'>" . $text(tr("Copy")) . "</button>"
                    . "<a class='open' href='" . $text($url) . "' target='_blank'>" . $text(tr("Open")) . "</a></div>");
            }
        });
        $view->getColumn("date_created")->setCellRenderer(new DateCell());
        $view->getColumn("title")->getCellRenderer()->setEscapeContents(true);
        $view->getColumn("feed_name")->getCellRenderer()->setEscapeContents(true);

        $this->enableSelection();
    }

    /**
     * The feeds of all the products on sale and where to give them; the copy buttons of the page
     */
    protected function renderChannels() : void
    {
        $text = fn(string $value) => htmlspecialchars($value, ENT_QUOTES);
        echo "<div class='ProductFeedsChannels'>";
        echo "<p>" . $text(tr("The products on sale (visible, with a price) - the channel reads the feed from its address by itself, once a day.")) . "</p>";
        echo "<p><b>" . $text(tr("Products in the feeds: %s", (new ProductFeed("google"))->count())) . "</b></p>";

        $channels = array(
            "google" => array(tr("Google Merchant Center"), tr("Products > Feeds > Add a feed > Scheduled fetch - the address below.")),
            "facebook" => array(tr("Meta (Facebook / Instagram catalog)"), tr("Commerce Manager > Catalog > Data sources > Add items > Data feed > Scheduled feed - the address below.")),
        );
        foreach ($channels as $channel => [$title, $how]) {
            $url = ProductFeed::FeedURL($channel);
            echo "<div class='feed'>";
            echo "<h3>" . $text($title) . "</h3>";
            echo "<div class='address'><input type='text' readonly value='" . $text($url) . "' aria-label='" . $text($title) . "'>";
            echo "<button type='button' class='copy'>" . $text(tr("Copy")) . "</button>";
            echo "<a class='open' href='" . $text($url) . "' target='_blank'>" . $text(tr("Open")) . "</a></div>";
            echo "<p class='how'>" . $text($how) . "</p>";
            echo "</div>";
        }
        echo "<h3>" . $text(tr("Your feeds")) . "</h3>";
        echo "<p>" . $text(tr("Made in Products: filter or select the products, then Export / Import > Create a feed. A feed of a filter follows the catalog; one of selected products keeps its list.")) . "</p>";
        echo "</div>";
        //copy to the clipboard (the field next to the button)
        echo "<script>document.addEventListener('click', (event) => {"
            . "const button = event.target instanceof Element ? event.target.closest('.ProductFeeds .address button.copy') : null; if (!button) return;"
            . "const input = button.parentElement.querySelector('input'); input.select();"
            . "navigator.clipboard?.writeText(input.value).then(() => { button.classList.add('done'); setTimeout(() => button.classList.remove('done'), 1500); });"
            . "});</script>";
    }
}
