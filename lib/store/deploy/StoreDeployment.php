<?php
include_once("utils/menu/MenuServiceLinks.php");
include_once("deploy/SiteDeployment.php");
include_once("store/deploy/StoreSeed.php");

/**
 * The deployment of a store site - the core site (SiteDeployment) with the store layer: the products module (the
 * layer routes admin, pages, products - config/routes.php gets news and faq), the
 * features of the store (--features, default shop and fast_order: the checkout and the account come with the shop),
 * config/include.php (sparkstore on the include path, the features) and config/store.php, the
 * frame of the store (StoreFrame, set up in the site init class/templates/init.php - no page class of its own),
 * the storefront link. A store site needs its database (--db).
 */
class StoreDeployment extends SiteDeployment
{
    //the sparkstore checkout as the web server sees it (default: this checkout)
    public string $sparkstorePath = "";

    /**
     * The store features of a new site (config/include.php) - --features=shop,fast_order; --features= a catalog
     * @var array<string>
     */
    public array $features = array("shop", "fast_order");

    public function __construct()
    {
        parent::__construct();
        $this->sparkstorePath = (string)realpath(__DIR__ . "/../../..");
        //the catalog of the seed (StoreSeed)
        SiteManifest::$LayerSeedKeys = StoreSeed::KEYS;
    }

    protected function layer() : string
    {
        return "sparkstore";
    }

    protected function pathsLine() : string
    {
        return "sparkbox: $this->sparkboxPath    sparkstore: $this->sparkstorePath    app path: $this->appPath";
    }

    protected function siteKind() : string
    {
        return "store site";
    }

    public function usage() : string
    {
        return parent::usage() . "  [--sparkstore=<path>] - the sparkstore checkout as the web server sees it (default: this one)\n"
            . "  [--features=shop,fast_order] - the store features of a new site (empty: a catalog)\n";
    }

    protected function argument(string $name, ?string $value) : void
    {
        if ($name === "sparkstore") {
            $this->sparkstorePath = rtrim((string)$value, "/");
            return;
        }
        if ($name === "features") {
            $features = array_values(array_filter(array_map("trim", explode(",", (string)$value))));
            foreach ($features as $feature) {
                if (!in_array($feature, array("shop", "fast_order"), true)) throw new Exception("--features: shop, fast_order - '$feature'");
            }
            $this->features = $features;
            $this->described[] = $name;
            return;
        }
        parent::argument($name, $value);
    }

    public function parseArguments(array $args) : void
    {
        parent::parseArguments($args);
        if ($this->creating() && $this->dbName === "") throw new Exception("a store site needs its database: --db=<name>:<password>");
    }

    protected function faces() : array
    {
        return array_merge(parent::faces(), array("store"));
    }

    /**
     * The store part of the manifest: the settings of config/store.php, the catalog parts the site init disables
     */
    protected function readManifest(string $root, SiteManifest $manifest, array &$notes) : void
    {
        parent::readManifest($root, $manifest, $notes);
        if ($manifest->face !== "store") return;
        $this->takeSettings($manifest, SiteManifest::ReadSettings("$root/config/store.php", $notes), $notes);
        $disabled = array();
        foreach (SiteManifest::ReadCallArguments("$root/class/templates/init.php", "CatalogParts::Disable") as $part) {
            $disabled[] = strtolower(preg_replace("/^CatalogParts::/", "", $part));
        }
        if (count($disabled) > 0) $manifest->catalog["disabled"] = $disabled;
    }

    protected function siteFeatures() : array
    {
        return $this->features;
    }

    protected function featureFolders() : array
    {
        return array_merge(parent::featureFolders(), array($this->sparkstorePath . "/lib/store/features"));
    }

    protected function enabledFeatures() : array
    {
        return $this->features;
    }

    protected function defaultSettings() : array
    {
        $settings = parent::defaultSettings();
        //the shop e-mail: orders, enquiries (the admin value in Content > Config wins when set)
        if ($this->adminEmail !== "") $settings["StoreConfig::ORDER_EMAIL"] = $this->adminEmail;
        $settings["StoreConfig::DEFAULT_CURRENCY"] = "EUR";
        $settings["StoreConfig::DEFAULT_CURRENCY_SYMBOL"] = "&euro;";
        return $settings;
    }

    protected function loadSettingClasses() : void
    {
        parent::loadSettingClasses();
        include_once("storeconfig.php");
    }

    /**
     * The catalog parts of the manifest - the store face
     */
    const array CATALOG_PARTS = array("brands", "sections", "classes", "variants");

    protected function checkManifest(SiteManifest $manifest, bool $create) : void
    {
        parent::checkManifest($manifest, $create);
        $unknown = array_diff(array_keys($manifest->catalog), array("disabled"));
        if (count($unknown) > 0) throw new Exception("manifest 'catalog': only 'disabled' - " . implode(", ", $unknown));
        $parts = array_diff($manifest->catalog["disabled"] ?? array(), StoreDeployment::CATALOG_PARTS);
        if (count($parts) > 0) throw new Exception("manifest 'catalog' 'disabled': " . implode(", ", StoreDeployment::CATALOG_PARTS) . " - not " . implode(", ", $parts));
        foreach ($manifest->features as $feature) {
            if (!in_array($feature, array("shop", "fast_order"), true)) throw new Exception("manifest 'features': shop, fast_order - not '$feature'");
        }
        StoreSeed::Check($manifest, $this->categoryPaths($manifest));
    }

    protected function applyManifest(SiteManifest $manifest) : void
    {
        parent::applyManifest($manifest);
        $this->features = $manifest->features;
    }

    protected function manifestFiles(SiteManifest $manifest) : array
    {
        $files = parent::manifestFiles($manifest);
        if ($manifest->face !== "store") return $files;

        $files["config/store.php"] = array(SiteManifest::SettingLines("StoreConfig", $manifest->settingsOf("StoreConfig")),
                                           fn(string $line) => SiteManifest::IsSettingLine($line, "StoreConfig"));

        $features = (count($manifest->features) > 0)
            ? array("Features::Enable(\"" . implode("\", \"", $manifest->features) . "\");")
            : array("//no features: a catalog");
        //the features, then the plugins (a plugin may need a feature)
        $files["config/include.php"] = array(array_merge($features, $this->pluginLines($manifest)),
                                             fn(string $line) => str_starts_with($line, "Features::Enable(") || static::IsPluginLine($line));

        $disabled = $manifest->catalog["disabled"] ?? array();
        $parts = (count($disabled) > 0)
            ? array("include_once(\"store/utils/CatalogParts.php\");",
                    "CatalogParts::Disable(" . implode(", ", array_map(fn($part) => "CatalogParts::" . strtoupper($part), $disabled)) . ");")
            : array("//every catalog part on (brands, sections, classes, variants)");
        $files["class/templates/init.php"] = array($parts, fn(string $line) => str_starts_with($line, "CatalogParts::Disable("));
        return $files;
    }

    /**
     * The store seed: the categories (a name under its parent once)
     */
    protected function seedContent(SiteManifest $manifest, string $baseDir) : void
    {
        //the places of the store pages (footer_page) - the seed pages take them
        include_once("store/utils/StorePageRoles.php");
        parent::seedContent($manifest, $baseDir);
    }

    /**
     * A new store takes the ordered pieces off the stock (an existing one without the setting does not)
     */
    protected function databaseDefaults() : void
    {
        include_once("beans/ConfigBean.php");
        include_once("store/utils/ProductPageSettings.php");
        $config = ConfigBean::Factory();
        $config->setSection(ProductPageSettings::SECTION);
        if (is_null($config->get(ProductPageSettings::ORDERS_TAKE_STOCK, null))) {
            $config->set(ProductPageSettings::ORDERS_TAKE_STOCK, 1);
            $this->say("  orders take the ordered pieces off the stock (Content > Config)");
        }
    }

    /**
     * The category paths of the seed - "Книги", "Книги/Романи"
     * @return string[]
     */
    protected function categoryPaths(SiteManifest $manifest) : array
    {
        return array_map(fn($item) => implode("/", array_merge($item[1], array($item[0]))), SiteManifest::CategoryList($manifest->seed["categories"] ?? array()));
    }

    /**
     * The files of the seed - also the photos of the catalog
     */
    protected function seedFiles(SiteManifest $manifest) : array
    {
        return array_values(array_unique(array_merge(parent::seedFiles($manifest), StoreSeed::Files($manifest))));
    }

    protected function seedLayerContent(SiteManifest $manifest, string $baseDir) : void
    {
        parent::seedLayerContent($manifest, $baseDir);
        if ($manifest->face !== "store") return;

        include_once("store/beans/ProductCategoriesBean.php");
        $categories = new ProductCategoriesBean();
        $added = $present = 0;
        $ids = array();
        foreach (SiteManifest::CategoryList($manifest->seed["categories"] ?? array()) as [$name, $parents]) {
            $parentID = (count($parents) > 0) ? ($ids[implode("/", $parents)] ?? 0) : 0;
            $catID = static::SeedFind($categories, array("parentID" => $parentID, "category_name" => $name));
            if ($catID > 0) {
                $present++;
            }
            else {
                $catID = $categories->insert(array("category_name" => $name, "parentID" => $parentID));
                $added++;
            }
            $ids[implode("/", array_merge($parents, array($name)))] = $catID;
        }
        $this->seedSay("categories", $added, $present);

        //the catalog: brands, sections, classes, options, products, the photos of the categories
        $catalog = new StoreSeed($baseDir, $ids, fn(string $what, int $added, int $present) => $this->seedSay($what, $added, $present));
        $catalog->seed($manifest);
    }

    /**
     * 'category:<name>/<sub name>' - the address of the seeded category (the category list of the products)
     * @throws Exception
     */
    protected function seedLink(string $link) : string
    {
        //a drawn item: '{category:<name>/<sub name>[:sub]}' takes the id of the category
        $drawn = MenuServiceLinks::Parse($link);
        if (is_array($drawn)) {
            [$kind, $target, $sub] = $drawn;
            if ($kind === "category") {
                include_once("store/beans/ProductCategoriesBean.php");
                $categories = new ProductCategoriesBean();
                $catID = 0;
                foreach (explode("/", $target) as $name) {
                    $catID = static::SeedFind($categories, array("parentID" => $catID, "category_name" => trim($name)));
                    if ($catID < 1) throw new Exception("seed menu link '$link': no category '$name'");
                }
                return MenuServiceLinks::Link("category", (string)$catID, $sub);
            }
            return $link;
        }
        if (!str_starts_with($link, "category:")) return parent::seedLink($link);
        include_once("store/beans/ProductCategoriesBean.php");
        include_once("store/utils/url/CategoryURL.php");
        $categories = new ProductCategoriesBean();
        $parentID = 0;
        $name = "";
        foreach (explode("/", substr($link, 9)) as $name) {
            $name = trim($name);
            $parentID = static::SeedFind($categories, array("parentID" => $parentID, "category_name" => $name));
            if ($parentID < 1) throw new Exception("seed menu link '$link': no category '$name'");
        }
        $url = new CategoryURL();
        $url->setCategoryID($parentID);
        $url->setCategoryName($name);
        return $url->toString();
    }

    /**
     * The modules a store manifest can route: those of the store layer (admin, pages, products are routed by it;
     * checkout and account by the shop feature)
     */
    protected function routeModules() : array
    {
        $modules = array();
        foreach (glob($this->sparkstorePath . "/lib/store/templates/modules/*", GLOB_ONLYDIR) as $folder) $modules[] = basename($folder);
        return array_values(array_unique(array_merge(parent::routeModules(), $modules)));
    }

    /**
     * category:<name>/<sub name> - a category of the seed
     */
    protected function checkSeedLink(string $link, SiteManifest $manifest) : void
    {
        //a drawn item (Content > Menu, the Type): {categories}, {categories::sub}, {category:<name>/<sub name>[:sub]},
        //{sections}, {brands}
        $drawn = MenuServiceLinks::Parse($link);
        if (is_array($drawn)) {
            [$kind, $target, $sub] = $drawn;
            if (!in_array($kind, array("category", "categories", "sections", "brands"), true)) throw new Exception("seed menu link '$link': " . $this->linkKinds());
            if ($kind === "category") $this->checkSeedLink("category:" . $target, $manifest);
            return;
        }
        if (!str_starts_with($link, "category:")) {
            parent::checkSeedLink($link, $manifest);
            return;
        }
        $path = array_map("trim", explode("/", substr($link, 9)));
        foreach (SiteManifest::CategoryList($manifest->seed["categories"] ?? array()) as [$name, $parents]) {
            if (array_merge($parents, array($name)) === $path) return;
        }
        throw new Exception("seed menu link '$link': no such category in the seed");
    }

    protected function linkKinds() : string
    {
        return "category:<name>/<sub name>, {categories[::sub]}, {category:<name>/<sub name>[:sub]}, {sections}, {brands}, " . parent::linkKinds();
    }

    protected function sayLayerSeed(SiteManifest $manifest) : void
    {
        foreach (SiteManifest::CategoryList($manifest->seed["categories"] ?? array()) as [$name, $parents]) {
            $this->say(str_repeat("  ", count($parents) + 2) . "category '$name'");
        }
        foreach (StoreSeed::Summary($manifest) as $line) $this->say("    $line");
    }

    protected function routes() : array
    {
        //admin, pages, products: routed by the store layer (sparkstore.php); checkout and account: by the shop feature
        return array_values(array_diff(parent::routes(), array("admin", "pages")));
    }

    protected function frontLinks() : array
    {
        return parent::frontLinks() + array("storefront" => $this->sparkstorePath . "/storefront");
    }

    protected function beanFolders() : array
    {
        return parent::beanFolders() + array($this->sparkstorePath . "/lib/store/beans" => "store/beans/");
    }

        protected function siteFiles() : array
    {
        $files = parent::siteFiles();
        $files["config/include.php"] = $this->includeFile();
        $files["config/store.php"] = $this->storeFile();
        return $files;
    }

    /**
     * config/include.php - sparkstore on the include path (next to sparkbox: a relative path, else the absolute one)
     * and the features of the site
     */
    protected function includeFile() : string
    {
        $sibling = (dirname($this->sparkstorePath) === dirname($this->sparkboxPath));
        $path = $sibling
            ? "Spark::PathParts(Spark::Get(Config::SPARKBOX_PATH), \"..\", " . var_export(basename($this->sparkstorePath), true) . ", \"lib\")"
            : var_export($this->sparkstorePath . "/lib", true);
        return "<?php\n//sparkstore/lib on the include path and in the loader locations (prefix 'store')\n"
            . "Spark::IncludePath($path, \"store\");\n\n//boot sparkstore\ninclude_once(\"sparkstore.php\");\n"
            . "\n//the store features of the site (shop, fast_order; none: a catalog) - the manifest block\n";
    }

    /**
     * config/store.php - the store settings (the shop e-mail: the root administrator)
     */
    protected function storeFile() : string
    {
        //the settings: the manifest block (StoreConfig::ORDER_EMAIL - the shop e-mail: orders, enquiries)
        return implode("\n", array("<?php", "//the store settings of the site - the block from config/manifest.php",
                                   "include_once(\"storeconfig.php\");", "")) . "\n";
    }

    /**
     * The frame of a store site: StorePage of the store modules, set up in the site init - the site css
     */
    protected function frameFiles() : array
    {
        return array("class/templates/init.php" => "<?php\n"
            . "//\n// The site init - every module request, before the init.php of the module: the store setup of the site and\n"
            . "// its frame (StoreFrame - the sections of StorePage: header, menu, footer ...).\n//\n"
            . "include_once(\"store/components/frame/StoreFrame.php\");\n\n"
            . "//the site css (the site layer)\n"
            . "StoreFrame::Stylesheet(Spark::Get(Config::LOCAL) . \"/css/site.css\");\n");
    }
}
