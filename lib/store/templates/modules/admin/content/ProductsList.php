<?php
include_once("utils/bulk/UpdateBulkAction.php");
include_once("store/utils/url/ProductURL.php");
include_once("utils/ImageSizes.php");
include_once("templates/content/BeanList.php");

include_once("store/beans/ProductsBean.php");
include_once("store/beans/ProductPhotosBean.php");
include_once("store/beans/ProductCategoriesBean.php");
include_once("store/beans/ProductClassesBean.php");
include_once("store/beans/ProductSectionsBean.php");
include_once("store/beans/BrandsBean.php");
include_once("store/responders/json/SectionChooserFormResponder.php");
include_once("store/responders/json/ImportUpdateFormResponder.php");
include_once("store/utils/export/ProductExportActions.php");
include_once("store/utils/feed/CreateFeedAction.php");
include_once("store/utils/SectionBulkAction.php");
include_once("components/InlineScript.php");
include_once("store/beans/ProductViewLogBean.php");
include_once("store/utils/CatalogParts.php");
include_once("store/utils/ProductsListQuery.php");
include_once("components/renderers/cells/TableCell.php");

class ScrollTopCookiesScript extends InlineScript implements IPageComponent
{
    protected function finalize() : void
    {
        $code = <<<JS
        //back from the editor: the list where it was (window.scrollY - window.scrollTop does not exist)
        document.querySelectorAll("[action='Edit']").forEach((element)=>{
            element.addEventListener("click", ()=>{
                Cookies.set('scrollY', window.scrollY, { expires: 0 });
            });
        });
        let scrollY = Cookies.get('scrollY');
        if (scrollY) {
            window.scrollTo(0, scrollY);
            Cookies.remove('scrollY');
        }
JS;
        $this->setCode($code);
        parent::finalize();
    }
}

class SectionChooserScript extends InlineScript implements IPageComponent
{
    protected function finalize() : void
    {
        $title = Spark::ScriptValue(tr("Choose sections"));
        $code = <<<JS
        function showSectionChooserForm(prodID)
        {
            let section_chooser = new JSONFormDialog();
            section_chooser.setTitle($title);
            section_chooser.setResponder("SectionChooserFormResponder");
            section_chooser.getJSONRequest().setParameter("prodID", prodID);
            section_chooser.show();
        }
JS;
        $this->setCode($code);
        parent::finalize();
    }
}

class ImportUpdateScript extends InlineScript implements IPageComponent
{
    protected function finalize() : void
    {
        $title = Spark::ScriptValue(tr("Choose a file"));
        $code = <<<JS
        function showImportUpdateDialog()
        {
            let import_dialog = new JSONFormDialog();
            import_dialog.setTitle($title);
            import_dialog.setResponder("ImportUpdateFormResponder");
            import_dialog.show();
        }
JS;
        $this->setCode($code);
        parent::finalize();
    }
}

class ProductsList extends BeanList {

    /**
     * The list columns of each catalog part
     * @return array<string, string[]>
     */
    public static function PartFields() : array
    {
        return array(
            CatalogParts::BRANDS => array("brand_name"),
            CatalogParts::SECTIONS => array("sections"),
            CatalogParts::CLASSES => array("class_name", "product_attributes"),
            CatalogParts::VARIANTS => array("product_variants"),
        );
    }
    protected ImportUpdateFormResponder $import_responder;

    /**
     * The columns without those of the disabled catalog parts
     * @param array<string, string> $fields name => title
     * @return array<string, string>
     */
    public static function EnabledFields(array $fields) : array
    {
        foreach (ProductsList::PartFields() as $part => $names) {
            if (CatalogParts::Enabled($part)) continue;
            foreach ($names as $name) unset($fields[$name]);
        }
        return $fields;
    }

    /**
     * The columns a site chooses (listFields) - those of a disabled catalog part are left out
     * @param array $list_fields
     * @return void
     */
    public function setListFields(array $list_fields) : void
    {
        parent::setListFields(ProductsList::EnabledFields($list_fields));
    }

    public function fillPageActions(ActionCollection $collection): void
    {
        parent::fillPageActions($collection);

        //Export / Import: the downloads of the selected products - none selected: of the whole list (its filter);
        //the edit file back (the import with its preview). The menu of the rows (ActionsMenu.js) - ListSelection.js
        //runs the items with 'data-bulk'
        $title = Spark::AttributeValue(tr("Export / Import - the selected products, else the whole list"));
        $item = fn(string $bulk, string $label) => "<a class='Action' action='$bulk' data-bulk='$bulk' href='#'>" . htmlspecialchars($label, ENT_QUOTES) . "</a>";
        $menu = new Action("ExportImport");
        $menu->setTagName("div");
        $menu->addClassName("ActionsMenu");
        $menu->addClassName("page");
        $menu->setContents(
            "<button type='button' class='more' popovertarget='ExportImportMenu' aria-label='$title' title='$title'></button>"
            . "<div class='list' id='ExportImportMenu' popover>"
            . $item("export_archive", tr("Catalog archive (ZIP)"))
            . $item("export_edit", tr("Export for editing (CSV)"))
            . "<hr>" . $item("create_feed", tr("Create a feed") . "…")
            . "<hr><a class='Action' action='import_update' href='javascript:showImportUpdateDialog()'>" . htmlspecialchars(tr("Import changes") . "…", ENT_QUOTES) . "</a>"
            . "</div>");
        $collection->append($menu);
    }

    public function __construct()
    {

        parent::__construct();
        $this->import_responder = new ImportUpdateFormResponder();

        new ImportUpdateScript();

        if (CatalogParts::Enabled(CatalogParts::SECTIONS)) {
            new SectionChooserFormResponder();
            new SectionChooserScript();
        }

        new ScrollTopCookiesScript();

        new ProductViewLogBean();

        $this->setBean(new ProductsBean());

        //the columns - those of a disabled catalog part are left out (CatalogParts); a site chooses and orders them
        //with listFields
        $this->fields = array(
            "cover_photo"=>"Cover Photo",
            "category_name"=>"Category",
            "brand_name"=>"Brand",
            "product_name"=>"Product Name",
            "sections"=>"Sections",
            "class_name"=>"Class",
            "product_attributes"=>"Attributes",
            "product_variants"=>"Variants",
            "price"=>"Price",
            "promo_price"=>"Promo Price",
            "stock_amount"=>"Stock Amount",
            "view_counter"=>"Views",
            "order_counter"=>"Ordered",
            "visible"=>"Visible",
        );
        $this->fields = ProductsList::EnabledFields($this->fields);

        $this->search->getForm()->getInput("keyword")->getRenderer()->input()->setAttribute("placeholder", tr("Search a product"));
        $this->search->getForm()->setColumns(ProductsListQuery::SearchColumns());
        $this->search->getForm()->getRenderer()->setMethod(FormRenderer::METHOD_GET);

        $this->initializeSearchForm();

        //TODO
//        foreach ($this->search->getForm()->inputNames() as $name) {
//            $this->getPage()->addParameterName($name);
//            $this->getPage()->addParameterName(KeywordSearch::SUBMIT_KEY);
//        }

        //the query of the list and its filter - shared with the feeds made from a filter
        $this->setIterator(ProductsListQuery::Query());
    }


    protected function initializeSearchForm() : void
    {
        $this->search->setLayout(FormRenderer::LAYOUT_VBOX);
        $form = $this->search->getForm();

        $field = DataInputFactory::Create(InputType::NESTED_SELECT, "filter_catID", "Category", 0);
        $field->skip_search_filter_processing = true;

        $bean1 = new ProductCategoriesBean();
        $rend = $field->getRenderer();

        $rend->setIterator(new SelectQuery($bean1->selectTree(array("category_name")), $bean1->key(), $bean1->table()));
        $rend->getItemRenderer()->setValueKey("catID");
        $rend->getItemRenderer()->setLabelKey("category_name");

        if ($rend instanceof SelectField) {
            $rend->setDefaultOption("--- All ---");
        }

        //$rend->input()?->setAttribute("onChange", "this.form.requestSubmit()");


        $form->insertInputBefore($field, "keyword");


        if (CatalogParts::Enabled(CatalogParts::BRANDS)) {
            $field = DataInputFactory::Create(InputType::SELECT, "filter_brand", "Brand", 0);
            $field->skip_search_filter_processing = true;

            $bean1 = new BrandsBean();
            $rend = $field->getRenderer();

            $rend->setIterator($bean1->query($bean1->key(), "brand_name"));
            $rend->getItemRenderer()->setValueKey("brand_name");
            $rend->getItemRenderer()->setLabelKey("brand_name");

            if ($rend instanceof SelectField) {
                $rend->setDefaultOption("--- All ---");
            }

            //$rend->input()?->setAttribute("onChange", "this.form.submit()");


            $form->insertInputBefore($field, "keyword");
        }

        if (CatalogParts::Enabled(CatalogParts::SECTIONS)) {
            $field = DataInputFactory::Create(InputType::SELECT, "filter_section", "Section", 0);
            $field->skip_search_filter_processing = true;

            $rend = $field->getRenderer();
            $sb = new SectionsBean();

            $rend->setIterator($sb->query($sb->key(),"section_title"));
            $rend->getItemRenderer()->setValueKey("section_title");
            $rend->getItemRenderer()->setLabelKey("section_title");

            if ($rend instanceof SelectField) {
                $rend->setDefaultOption("--- All ---");
            }

            //$rend->input()?->setAttribute("onChange", "this.form.submit()");

            $form->insertInputBefore($field, "keyword");
        }

        if (CatalogParts::Enabled(CatalogParts::CLASSES)) {
            $field = DataInputFactory::Create(InputType::SELECT, "filter_class", "Product Class", 0);
            $field->skip_search_filter_processing = true;

            $rend = $field->getRenderer();
            $sb = new ProductClassesBean();

            $rend->setIterator($sb->query($sb->key(),"class_name"));
            $rend->getItemRenderer()->setValueKey("class_name");
            $rend->getItemRenderer()->setLabelKey("class_name");

            if ($rend instanceof SelectField) {
                $rend->setDefaultOption("--- All ---");
            }

            //$rend->input()?->setAttribute("onChange", "this.form.submit()");

            $form->insertInputBefore($field, "keyword");
        }
    }

    public function processInput() : void
    {
        //parent::processInput();

        $this->search->processInput();

        if ($this->search->isProcessed()) {
            //the values of the filter form (validated by its inputs) - ProductsListQuery applies them
            $values = array();
            $form = $this->search->getForm();
            foreach (ProductsListQuery::NAMES as $name) {
                if ($form->haveInput($name)) $values[$name] = $form->getInput($name)->getValue();
            }
            ProductsListQuery::Apply($this->query->stmt, $values);
        }

        $this->query->stmt->setMeta("ProductListSelect");

    }

    protected function initItemActions(ActionCollection $act): void
    {
        parent::initItemActions($act);

        $act->append(Action::RowSeparator());

        $actGallery = TemplateBeanContent::CreateAction("Photo Gallery", tr("Photo Gallery"), "gallery/");
        $actGallery->getURL()->add(new DataParameter("prodID"));
        $act->append($actGallery);

        //the product page as the visitors see it - also a product not on sale (the preview to an administrator)
        $act->append(Action::RowSeparator());
        $actPreview = new Action("Preview");
        $actPreview->setURL(new ProductURL());
        $actPreview->setContents(tr("Preview"));
        $actPreview->setAttribute("target", "_blank");
        $act->append($actPreview);

        if (CatalogParts::Enabled(CatalogParts::SECTIONS)) {
            $act->append(Action::RowSeparator());

            $actSections = new Action("Sections", "javascript:showSectionChooserForm(%prodID%)", array(new DataParameter("prodID", $this->bean->key())));
            $actSections->setContents(tr("Sections"));
            $act->append($actSections);
        }

        if (CatalogParts::Enabled(CatalogParts::VARIANTS)) {
            $act->append(Action::RowSeparator());

            $actOptions = TemplateBeanContent::CreateAction("Options", tr("Options"), "/store/options/");
            $actOptions->getURL()->add(new DataParameter("prodID"));
            $act->append($actOptions);

            $act->append(Action::RowSeparator());

            $actVariants = TemplateBeanContent::CreateAction("Variants", tr("Variants"), "variants/");
            $actVariants->getURL()->add(new DataParameter("prodID"));
            $act->append($actVariants);
        }
    }

    public function initialize() : void
    {
        parent::initialize();

        $tableView = $this->tableView();

        $ticr1 = new ImageCell(ImageSize::Small);
        $ticr1->setBean(new ProductPhotosBean());
        $ticr1->setLimit(1);
        $tableView->getColumn("cover_photo")->setCellRenderer($ticr1);

        $tableView->getColumn("visible")->setCellRenderer(new BooleanCell("Yes", "No"));

        //the category column: the path of the category (its parents first)
        if ($tableView->haveColumn("category_name")) {
            $tableView->getColumn("category_name")->setCellRenderer(new class extends TableCell {
                public function setData(array $data) : void
                {
                    parent::setData($data);
                    $this->setText((string)($data["category_path"] ?? $data["category_name"] ?? ""));
                }
            });
        }

        //rows can be selected - Delete, Show / Hide, the downloads, a feed of the selection (also of the whole list: Export / Import)
        $bulk = $this->enableSelection();
        $bulk->addAction(new UpdateBulkAction("show", tr("Show"), array("visible" => 1)));
        $bulk->addAction(new UpdateBulkAction("hide", tr("Hide"), array("visible" => 0)));
        //into a section / out of it - the section chosen in a dialog
        if (CatalogParts::Enabled(CatalogParts::SECTIONS) && count(SectionBulkAction::Sections()) > 0) {
            $bulk->addAction(new SectionBulkAction(SectionBulkAction::ADD));
            $bulk->addAction(new SectionBulkAction(SectionBulkAction::REMOVE));
        }
        $bulk->addAction(new ExportEditCSVAction());
        $bulk->addAction(new CatalogArchiveAction());
        $bulk->addAction(new CreateFeedAction());

    }
}