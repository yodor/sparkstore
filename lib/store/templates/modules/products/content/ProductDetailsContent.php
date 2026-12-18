<?php
include_once("store/utils/StoreImageSize.php");
include_once("utils/script/Marketing.php");
include_once("store/templates/modules/products/content/ProductContent.php");
include_once("store/beans/SellableProducts.php");
include_once("store/beans/ProductViewLogBean.php");
include_once("store/utils/SellableItem.php");
include_once("store/components/renderers/items/ProductDetailsItem.php");
include_once("store/components/TapeSameCategory.php");
include_once("store/objects/data/GTMViewItemEvent.php");
include_once("components/TextComponent.php");
include_once("components/Action.php");
include_once("utils/url/URLParameter.php");
include_once("components/Container.php");
include_once("auth/AdminAuthenticator.php");

/**
 * A product (products module path 'details' - /products/<prodID>/<slug>/): the breadcrumb, the details item, the
 * product tapes. One address per product (301 to the current slug), the title and description of the product,
 * the og / twitter product tags, the GTM view item event, the view counter.
 *
 * A site subclasses it in its products content folder and names it in its path file details.php:
 *  - createDetailsItem() - its own details item (BookshopDetailsItem)
 *  - productTitle() - its own title rule
 *  - initProductTapes() - its own tapes
 * An unknown product answers 404.
 */
class ProductDetailsContent extends ProductContent
{
    protected ?SellableProducts $bean = null;

    protected ?SellableItem $sellable = null;

    protected ?ProductDetailsItem $item = null;

    /**
     * The product is not on sale and an administrator looks at it (Preview)
     */
    protected bool $preview = false;

    public function initialize() : void
    {
        $page = SparkPage::Instance();
        $this->cmp = new Container(false);

        //the body class of the former page class - the site css (.ProductDetailsPage ...)
        $page->body()->addClassName("ProductDetailsPage");

        new ProductViewLogBean();
        $this->bean = new SellableProducts();

        try {
            //needs the default parser set correctly (the site StorePage)
            $this->sellable = SellableItem::Load((int)($_GET["prodID"] ?? -1));
        }
        catch (Exception $e) {
            Debug::ErrorLog("Product not available: " . $e->getMessage());
            $this->sellable = $this->previewItem((int)($_GET["prodID"] ?? -1));
            if (is_null($this->sellable)) {
                $this->notFound($page);
                return;
            }
            $this->preview = true;
        }

        $this->loadCategoryPath($this->sellable->getCategoryID());

        $this->item = $this->createDetailsItem();

        //one address per product: /products/<prodID>/<current name slug>/ - other addresses get a 301
        Module::RedirectCanonical($this->item->getURL());
        $page->setContentURL($this->item->getURL());
        $page->head()->addCanonicalParameter("prodID");
        $page->head()->addCanonicalParameter("product_name");

        $prodID = $this->sellable->getProductID();
        if (!$this->preview) {
            register_shutdown_function(function() use ($prodID) {
                ProductDetailsContent::UpdateViewCounter($prodID);
            });
        }

        $page->head()->addCSS(Spark::Get(StoreConfig::STORE_LOCAL) . "/css/product_details.css");
        $page->head()->addCSS(Spark::Get(StoreConfig::STORE_LOCAL) . "/css/ProductListItem.css");

        //the main landmark of the page
        if ($page instanceof StorePage) {
            $page->getMainSection()->content()->setTagName("main");
            $page->getMainSection()->content()->setRole("main");
        }

        if ($this->preview) {
            $this->initPreview($page);
        }
        else {
            $conversion = Marketing::Conversion(GTMConvParam::VIEW_PDP);
            if ($conversion) $page->head()->addScript($conversion);

            $viewItemEvent = new GTMViewItemEvent();
            $viewItemEvent->setSellable($this->sellable);
            $page->head()->addScript($viewItemEvent);
        }

        $this->cmp->items()->append($this->breadcrumb);
        $this->cmp->items()->append($this->item);
        $this->initProductTapes();

        $this->item->setCategories($this->getCategoryPath());
        $this->item->initialize();
        $this->fillBreadCrumb();

        //the SEO title of the product, else the title rule (productTitle)
        $this->config->title = ($this->sellable->getSeoTitle() !== "") ? $this->sellable->getSeoTitle() : $this->productTitle();
        $page->setMetaDescription($this->productDescription());
    }

    /**
     * The product not on sale, when an administrator is logged in - null for anyone else or an unknown product
     * @param int $prodID
     * @return SellableItem|null
     */
    protected function previewItem(int $prodID) : ?SellableItem
    {
        if ($prodID < 1 || !ProductDetailsContent::CanPreview()) return null;
        try {
            return SellableItem::Preview($prodID);
        }
        catch (Exception $e) {
            Debug::ErrorLog("No preview: " . $e->getMessage());
            return null;
        }
    }

    /**
     * An administrator is logged in (the session of the site is shared with the admin) - only read: a visitor
     * without a session cookie does not get one (Session reads do not start a session)
     */
    public static function CanPreview() : bool
    {
        return (new AdminAuthenticator())->authorize() instanceof AuthContext;
    }

    /**
     * The preview of a product not on sale: not indexed, not counted, no buy buttons, a bar with the way back
     * to the editor
     * @param SparkPage $page
     * @return void
     */
    protected function initPreview(SparkPage $page) : void
    {
        $page->head()->addMeta("robots", "noindex, nofollow");
        header("Cache-Control: private, no-store");
        $page->body()->addClassName("ProductPreview");

        $this->item->sidePane()->disableCartButtons();
        $this->item->sidePane()->disablePaymentButtons();

        $bar = new Container(false);
        $bar->setComponentClass("PreviewBar");
        $bar->setAttribute("role", "status");
        $text = new TextComponent();
        $text->setText(tr("Preview: this product is not on sale"));
        $bar->items()->append($text);
        $editor = Module::URL("admin", "store/products");
        if ($editor instanceof URL) {
            $editor->add(new URLParameter("editID", (string)$this->sellable->getProductID()));
            $edit = new Action("Edit", $editor->toString());
            $edit->setContents(tr("Edit"));
            $bar->items()->append($edit);
        }
        $this->cmp->items()->append($bar);
    }

    /**
     * The product is not available: 404, not indexed, a message in the page
     * @param SparkPage $page
     * @return void
     */
    protected function notFound(SparkPage $page) : void
    {
        http_response_code(404);
        $page->head()->addMeta("robots", "noindex");
        $this->config->title = tr("Product not found");
        $message = new TextComponent("", "description");
        $message->setTagName("div");
        $message->setText(tr("This product is not available."));
        $this->cmp->items()->append($message);
    }

    /**
     * The details item of the product - a site returns its own
     * @return ProductDetailsItem
     */
    protected function createDetailsItem() : ProductDetailsItem
    {
        return new ProductDetailsItem($this->sellable);
    }

    /**
     * The tapes under the product - a site adds its own
     * @return void
     */
    protected function initProductTapes() : void
    {
        $this->cmp->items()->append(new TapeSameCategory($this->sellable));
    }

    /**
     * The page title - the product title; a site sets its own rule
     * @return string
     */
    protected function productTitle() : string
    {
        return $this->sellable->getTitle();
    }

    /**
     * The meta description: the seo description, else the description, else the title
     * @return string
     */
    protected function productDescription() : string
    {
        $description = $this->sellable->getTitle();
        if ($this->sellable->getSeoDescription()) {
            $description = $this->sellable->getSeoDescription();
        }
        else if ($this->sellable->getDescription()) {
            $description = $this->sellable->getDescription();
        }
        return trim($description);
    }

    /**
     * The breadcrumb ends with the product
     * @return array
     */
    protected function constructPathActions() : array
    {
        $actions = parent::constructPathActions();
        $actions[] = new Action($this->sellable->getTitle(), $this->item->getURL()->toString(), array());
        return $actions;
    }

    /**
     * The og / twitter product tags - after the frame finalized the title
     * @param SparkPage $page
     * @return void
     */
    public function finalizeHead(SparkPage $page) : void
    {
        if (!($this->sellable instanceof SellableItem) || !($this->item instanceof ProductDetailsItem)) return;

        $page->head()->addOGTag("type", "product");
        //Facebook product tags: 'product:' without 'og:'
        $page->head()->addPropertyTag("product:price:amount", sprintf("%0.2f", $this->sellable->getPriceInfo()->getSellPrice()));
        $page->head()->addPropertyTag("product:price:currency", Spark::Get(StoreConfig::DEFAULT_CURRENCY));

        $main_photo = $this->sellable->getMainPhoto();
        if ($main_photo instanceof StorageItem) {
            //the shares (Facebook asks 1200px or more): the 1280 box of StoreImageSize::Zoom, a smaller original as it is
            $imageURL = $main_photo->hrefImage(StoreImageSize::Zoom->value, StoreImageSize::Zoom->value)->fullURL();
            //no image:width / image:height - the box is a bound, the real size follows the photo
            $page->head()->addOGTag("image", $imageURL);
            $page->head()->addOGTag("image:alt", $this->sellable->getTitle());
            $page->head()->addMeta("twitter:card", "summary_large_image");
            $page->head()->addMeta("twitter:image", $imageURL);
        }
    }

    public function getSellable() : ?SellableItem
    {
        return $this->sellable;
    }

    public function getDetailsItem() : ?ProductDetailsItem
    {
        return $this->item;
    }

    public static function UpdateViewCounter(int $prodID) : void
    {
        Debug::ErrorLog("Updating view counter for prodID: " . $prodID);
        try {
            $insert = SQLInsert::Table("product_view_log");
            $insert->set("prodID", $prodID);
            $insert->set("view_counter", 1);
            $insert->set("order_counter", 0);
            $insert->on(" DUPLICATE KEY UPDATE view_counter=view_counter+1");
            $query = new DBQuery();
            $query->exec($insert);
        }
        catch (Exception $e) {
            Debug::ErrorLog("Unable to increment view counter: " . $e->getMessage());
        }
    }
}
