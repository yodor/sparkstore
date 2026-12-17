<?php
include_once("storage/StorageItem.php");
include_once("store/utils/PriceInfo.php");

class VariantItem implements JsonSerializable
{
    protected $option_name;
    protected $option_values = array();
    protected $gallery_items = array();
    /**
     * value => the amount the value adds to the price of the product (product_variants.variant_price) - 0 when none
     * @var array<string, float>
     */
    protected array $addons = array();
    //kept for carts stored in sessions before the add-on amounts (unused)
    protected $prices = array();

    protected $selectedIndex = -1;
    protected $instock = true;

    public function __construct(string $name)
    {
        $this->option_name = $name;
    }

    public function getName() : string
    {
        return $this->option_name;
    }

    public function addParameter(string $value)
    {
        $this->option_values[] = $value;
    }

    public function getParameters() : array
    {
        return $this->option_values;
    }

    public function setSelected(string $value)
    {
        $found = array_search($value, $this->option_values);
        if ($found === FALSE) throw new Exception("Variant parameter not found");
        $this->selectedIndex = (int)$found;

    }

    public function getSelected() : string
    {
        if ($this->selectedIndex<0) throw new Exception("Variant parameter not found");
        return $this->option_values[$this->selectedIndex];
    }

    public function getSelectedIndex() : int
    {
        return $this->selectedIndex;
    }

    public function haveParameter(string $value) : bool
    {
        return in_array($value, $this->option_values);
    }

    public function addGalleryItem(string $value, StorageItem $si)
    {
        $this->gallery_items[$value][] = $si;
    }

    /**
     * The photos of the value '$value' (the variant photos of the product)
     * @return StorageItem[]
     */
    public function galleryItems(string $value) : array
    {
        return $this->gallery_items[$value] ?? array();
    }

    /**
     * The amount '$value' adds to the price (XXL +2.00) - 0 for none
     */
    public function setPriceAddon(string $value, float $amount) : void
    {
        $this->addons[$value] = $amount;
    }

    public function priceAddon(string $value) : float
    {
        return $this->addons[$value] ?? 0.0;
    }

    /**
     * The amount the chosen value adds - 0 with none chosen
     */
    public function selectedAddon() : float
    {
        if ($this->selectedIndex < 0) return 0.0;
        return $this->priceAddon((string)$this->option_values[$this->selectedIndex]);
    }

    public function setInstock(bool $mode)
    {
        return $this->instock = $mode;
    }

    public function isInstock() : bool
    {
        return $this->instock;
    }

    public function jsonSerialize() : array
    {
        return get_object_vars($this);
    }
}