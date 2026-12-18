<?php
include_once("utils/ImageSizes.php");

/**
 * The image sizes of the store - the product list items (the cart), the product page and its 2x. The core has Tiny,
 * Small and Thumbnail (ImageSize); sparkstore.php enables these with them (ImageSizes). Every Image offers the
 * enabled sizes up to 2x of its own as its srcset (ImageSizes::Candidates): Item 275 - 512, 640; Large 640 - 1280.
 */
enum StoreImageSize : int implements IImageSize
{
    //the product list items, the cart
    case Item = 275;
    //the product page
    case Large = 640;
    //the 2x of the product page photo (its srcset - phones, Retina and 4K screens), the product feeds
    case Zoom = 1280;

    public function pixels() : int
    {
        return $this->value;
    }
}
