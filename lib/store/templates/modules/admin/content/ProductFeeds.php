<?php
include_once("templates/TemplateContent.php");
include_once("components/Container.php");
include_once("components/ClosureComponent.php");
include_once("store/utils/feed/ProductFeed.php");
include_once("store/beans/SellableProducts.php");

/**
 * Admin > Store > Feeds: the addresses of the product feeds (ProductFeed) to give to the shopping channels once -
 * they fetch the feed on their own schedule; the count of the products in them
 */
class ProductFeeds extends TemplateContent
{
    public function initialize(): void
    {
        $this->cmp = new Container(false);
        $this->cmp->setComponentClass("ProductFeeds");
        $this->cmp->items()->append(new ClosureComponent(function () {
            $text = fn(string $value) => htmlspecialchars($value, ENT_QUOTES);
            $count = $this->countProducts();
            echo "<p>" . $text(tr("The products on sale (visible, with a price) - the channel reads the feed from its address by itself, once a day.")) . "</p>";
            echo "<p><b>" . $text(tr("Products in the feeds: %s", $count)) . "</b></p>";

            $channels = array(
                "google" => array(tr("Google Merchant Center"), tr("Products > Feeds > Add a feed > Scheduled fetch - the address below.")),
                "facebook" => array(tr("Meta (Facebook / Instagram catalog)"), tr("Commerce Manager > Catalog > Data sources > Add items > Data feed > Scheduled feed - the address below.")),
            );
            foreach ($channels as $channel => [$title, $how]) {
                $url = ProductFeed::FeedURL($channel);
                $id = "feed_$channel";
                echo "<div class='feed'>";
                echo "<h3>" . $text($title) . "</h3>";
                echo "<div class='address'><input type='text' readonly id='$id' value='" . $text($url) . "' aria-label='" . $text($title) . "'>";
                echo "<button type='button' class='copy' data-copy='$id'>" . $text(tr("Copy")) . "</button>";
                echo "<a class='open' href='" . $text($url) . "' target='_blank'>" . $text(tr("Open")) . "</a></div>";
                echo "<p class='how'>" . $text($how) . "</p>";
                echo "</div>";
            }
            //copy to the clipboard
            echo "<script>document.querySelectorAll('.ProductFeeds button.copy').forEach((button) => button.addEventListener('click', () => {"
                . "const input = document.getElementById(button.dataset.copy); input.select();"
                . "navigator.clipboard?.writeText(input.value).then(() => { button.classList.add('done'); setTimeout(() => button.classList.remove('done'), 1500); });"
                . "}));</script>";
        }, false));
    }

    protected function countProducts() : int
    {
        $bean = new SellableProducts();
        $query = $bean->query("prodID");
        $query->stmt->where()->expression("visible = 1 AND sell_price > 0");
        $query->stmt->group_by = " prodID ";
        return $query->count();
    }
}
