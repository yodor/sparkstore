<?php
include_once("store/utils/StoreImageSize.php");
include_once("utils/ImageSizes.php");
include_once("components/renderers/items/ListItem.php");
include_once("components/renderers/IHeadContents.php");
include_once("components/renderers/IPhotoRenderer.php");
include_once("storage/StorageItem.php");

include_once("store/utils/url/ProductURL.php");
include_once("utils/url/DataParameter.php");

include_once("store/beans/ProductPhotosBean.php");
include_once("store/beans/ProductVariantPhotosBean.php");

include_once("store/components/PriceLabel.php");
include_once("store/components/CurrencyLabel.php");
include_once("store/utils/ProductPageSettings.php");
include_once("utils/IDataResultConsumer.php");

class ProductDetails extends Action implements IDataResultConsumer
{
    protected ProductListItem $item;

    protected Component $brand;
    protected Component $title;
    protected Component $swatches;
    protected Container $info;
    protected Container $priceLabel;

    public function __construct(ProductListItem $item)
    {
        parent::__construct();
        $this->setComponentClass("details");
        $this->item = $item;

        //the brand above the name (Content > Config > Product Page)
        $this->brand = new Component(false);
        $this->brand->setComponentClass("brand");
        $this->brand->setRenderEnabled(false);
        $this->items()->append($this->brand);

        $this->title = new Component(false);
        $this->title->setComponentClass("product_name");
        $this->title->setAttribute("itemprop", "name");
        $this->title->setTagName("h3");
        $this->title->setText($item->getTitle());
        $this->items()->append($this->title);

        //the photos of the values (the colours): a tiny photo each, the product's own first
        $this->swatches = new Component(false);
        $this->swatches->setComponentClass("swatches");
        $this->swatches->setRenderEnabled(false);
        $this->items()->append($this->swatches);

        //additional info like brand, author, publisher etc. - disabled by default
        $this->info = new Container(false);
        $this->info->setComponentClass("info");
        $this->info->setRenderEnabled(false);
        $this->items()->append($this->info);

        $this->priceLabel = new Container(false);
        $this->priceLabel->setComponentClass("PriceTag");
        $this->items()->append($this->priceLabel);


        $curLabel = new PriceLabel();
        $curLabel->setCurrencyLabels(Spark::Get(StoreConfig::DEFAULT_CURRENCY), Spark::Get(StoreConfig::DEFAULT_CURRENCY_SYMBOL));
        $this->priceLabel->items()->append($curLabel);

    }

    public function setData(array $data) : void
    {
        parent::setData($data);
        $this->title->setText((string)$this->data["product_name"]);

        $this->swatches->setRenderEnabled(false);
        $variantPhotos = array_filter(explode(",", (string)($this->data["variant_photos"] ?? "")));
        if (count($variantPhotos) > 0) {
            $photos = array();
            if ((int)($this->data["ppID"] ?? 0) > 0) $photos[] = new StorageItem((int)$this->data["ppID"], ProductPhotosBean::class);
            foreach ($variantPhotos as $pvpID) $photos[] = new StorageItem((int)$pvpID, ProductVariantPhotosBean::class);
            $max = 5;
            $html = "";
            foreach (array_slice($photos, 0, $max) as $si) {
                $html .= "<img src='" . Spark::AttributeValue($si->hrefImage(ImageSize::Tiny->value, ImageSize::Tiny->value)->toString())
                    . "' alt='' loading='lazy' width='22' height='22'>";
            }
            if (count($photos) > $max) $html .= "<span class='more'>+" . (count($photos) - $max) . "</span>";
            $this->swatches->setContents($html);
            $this->swatches->setRenderEnabled(true);
        }

        $brand = (string)($this->data["brand_name"] ?? "");
        $this->brand->setRenderEnabled($brand !== "" && ProductPageSettings::ShowBrand(ProductPageSettings::SHOW_BRAND_LIST));
        $this->brand->setText($brand);

        $this->priceLabel->setRenderEnabled(true);
        if ($this->data["sell_price"] < 1) {
            $this->priceLabel->setRenderEnabled(false);
            return;
        }

        $availability = "https://schema.org/OutOfStock";
        $this->priceLabel->setAttribute("no_stock");
        if ($this->data["stock_amount"]>0) {
            $availability = "https://schema.org/InStock";
            $this->priceLabel->removeAttribute("no_stock");
        }
        $validity = date("Y-m-d", strtotime("+1 year"));


        $defLabel = $this->priceLabel->items()->getByName(Spark::Get(StoreConfig::DEFAULT_CURRENCY));
        if ($defLabel instanceof PriceLabel) {
            $defLabel->availability()->setHref($availability);
            $defLabel->validUntil()->setContent($validity);

            $defLabel->priceOld()->setAmount(null);
            if ($this->item->isPromo()) {
                $defLabel->priceOld()->setAmount($this->data["price"]);
            }

            $defLabel->priceSell()->setAmount($this->data["sell_price"]);

            if (!$this->item->isProductLinkedDataEnabled()) {
                $defLabel->disableLinkedData();
            }
        }

    }

    public function collectDataKeys(): array
    {
        return ["price", "sell_price", "product_name"];
    }
}

class ProductPhoto extends Action implements IDataResultConsumer
{
    protected Image $image;
    protected Component $discountLabel;
    protected Component $blend;
    protected ProductListItem $item;

    public function __construct(ProductListItem $item)
    {
        parent::__construct();
        $this->item = $item;

        $this->setComponentClass("photo");

        $this->image = new Image();
        $this->image->setAttribute("itemprop", "image");
        $this->image->setStorageItem(new StorageItem());

        $this->image->setPhotoSize(StoreImageSize::Item, StoreImageSize::Item);

        $this->items()->append($this->image);

        $this->discountLabel = new Component(false);
        $this->discountLabel->setComponentClass("discount_label");
        $this->discountLabel->setRenderEnabled(false);
        $this->items()->append($this->discountLabel);

        $this->blend = new Component(false);
        $this->blend->setComponentClass("blend");
        $this->blend->setRenderEnabled(false);
        $this->items()->append($this->blend);
    }

    public function getDiscountLabel() : Component
    {
        return $this->discountLabel;
    }

    public function getBlend() : Component
    {
        return $this->blend;
    }

    public function getImage() : Image
    {
        return $this->image;
    }

    public function setData(array $data) : void
    {
        parent::setData($data);

        $productName = $this->data["product_name"];
        $this->setAttribute("title", $productName);

        $this->image->setTitle($productName);
        $this->image->getStorageItem()->setData($data);
        $this->image->getStorageItem()->setName($productName);

        $this->discountLabel->setContents("");
        $this->discountLabel->setRenderEnabled(false);
        $this->blend->setRenderEnabled(false);

        if ($this->item->isPromo()) {
            $discountPercent = $this->item->getDiscountPercent();
            if ($discountPercent>0) {
                $this->discountLabel->setContents(" -".$discountPercent."%");
            }
            else {
                $this->discountLabel->setContents(tr("Promo"));
            }
        }

        if ($this->data["stock_amount"]<1) {
            $this->discountLabel->setContents(tr("Out of stock"));
            $this->blend->setRenderEnabled(true);
        }
        if ($this->discountLabel->getContents()) {
            $this->discountLabel->setRenderEnabled(true);
        }

        //$this->image->setAttribute("pos", $this->item->getPosition());
        $this->image->removeAttribute("fetchpriority");
        $this->image->removeAttribute("loading");

        if ($this->item->getPosition()<2) {
            $this->image->setAttribute("fetchpriority","high");
            $this->image->setAttribute("loading", "eager");
        }
        else {
            $this->image->setAttribute("loading", "lazy");
        }
    }

    public function collectDataKeys(): array
    {
        return ["stock_amount", "product_name", "ppID"];
    }
}



class ProductListItem extends ListItem implements IHeadContents, IPhotoRenderer, IDataResultConsumer
{

    /**
     * Details page of this inventory
     * @var ProductURL
     */
    protected ProductURL $detailsURL;

    protected bool $productLinkedDataEnabled = true;

    protected Container $wrap;

    protected Meta $skuMeta;
    protected Meta $categoryMeta;
    protected Meta $urlMeta;

    protected ProductPhoto $productPhoto;
    protected ProductDetails $productDetails;

    protected string $defaultItemType = "https://schema.org/Product";

    public function __construct()
    {
        parent::__construct();

        $this->detailsURL = new ProductURL();

        $this->setComponentClass("ProductListItem");
        $this->setTagName("li");

        //actial product itemtype
        $this->wrap = new Container(false);
        $this->wrap->setComponentClass("wrap");
        $this->wrap->setAttribute("itemprop", "item");
        $this->wrap->setAttribute("itemscope");
        $this->wrap->setAttribute("itemtype", $this->defaultItemType);
        $this->wrap->setTagName("article");

        $this->skuMeta = new Meta();
        $this->skuMeta->setAttribute("itemprop", "sku");
        $this->wrap->items()->append($this->skuMeta);

        $this->categoryMeta = new Meta();
        $this->categoryMeta->setAttribute("itemprop", "category");
        $this->wrap->items()->append($this->categoryMeta);

        $this->urlMeta = new Meta();
        $this->urlMeta->setAttribute("itemprop", "url");
        $this->wrap->items()->append($this->urlMeta);

        $this->productPhoto = $this->CreatePhoto();
        $this->productPhoto->setURL($this->detailsURL);
        $this->productPhoto->getImage()->getStorageItem()->className = ProductPhotosBean::class;
        $this->productPhoto->getImage()->getStorageItem()->setValueKey("ppID");
        $this->wrap->items()->append($this->productPhoto);

        $this->productDetails = $this->CreateDetails();
        $this->productDetails->setURL($this->detailsURL);
        $this->wrap->items()->append($this->productDetails);

        $this->items()->append($this->wrap);
    }

    protected function CreatePhoto() : ProductPhoto
    {
        return new ProductPhoto($this);
    }

    protected function CreateDetails() : ProductDetails
    {
        return new ProductDetails($this);
    }

    public function getDetailsURL(): URL
    {
        return $this->detailsURL;
    }

    public function requiredStyle(): array
    {
        $arr = parent::requiredStyle();
        $arr[] = Spark::Get(StoreConfig::STORE_LOCAL) . "/css/ProductListItem.css";
        return $arr;
    }

    public function setPhotoSize(int|IImageSize $width, int|IImageSize $height = 0) : void
    {
        $this->productPhoto->getImage()->setPhotoSize($width, $height);
    }

    public function getPhotoWidth(): int
    {
        return $this->productPhoto->getImage()->getPhotoWidth();
    }

    public function getPhotoHeight(): int
    {
        return $this->productPhoto->getImage()->getPhotoHeight();
    }

    public function setData(array $data) : void
    {
        parent::setData($data);
        $this->setAttribute("prodID", $this->data["prodID"]);

        $this->detailsURL->setData($data);

        $this->productPhoto->setData($data);
        $this->productDetails->setData($data);

        $this->skuMeta->setContent($this->data["prodID"]);
        $this->categoryMeta->setContent($this->data["category_name"]);
        $this->urlMeta->setContent($this->detailsURL->fullURL());
    }

    public function isPromo() : bool
    {
        return ((float)$this->data["price"] != (float)$this->data["sell_price"] && (float)$this->data["price"]>0);
    }

    public function getDiscountPercent(): float
    {
        $discountPercent = $this->data["discount_percent"];
        if ($discountPercent==0) {
            if ($this->isPromo()) {
                $discountPercent = 100.00 - ((float)($this->data["sell_price"] / $this->data["price"]) * 100.00);
            }
        }
        return round($discountPercent,2);
    }

    public function isProductLinkedDataEnabled() : bool
    {
        return $this->productLinkedDataEnabled;
    }

    public function disableProductLinkedData() : void
    {
        $this->productLinkedDataEnabled = false;
        $this->wrap->removeAttribute("itemtype");
        $this->skuMeta->setRenderEnabled(false);
        $this->categoryMeta->setRenderEnabled(false);
    }

    public function collectDataKeys(): array
    {
        $keys = ["prodID", "category_name", "price", "sell_price", "discount_percent", "ppID"];
        return array_unique(array_merge($keys, $this->productPhoto->collectDataKeys(), $this->productDetails->collectDataKeys()));
    }
}