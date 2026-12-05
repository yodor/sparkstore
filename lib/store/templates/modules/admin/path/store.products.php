<?php
include_once("store/utils/CheckStockState.php");
include_once("db/DBExpression.php");
include_once("templates/content/BeanEditor.php");
include_once("store/beans/ProductsBean.php");
include_once("store/forms/ProductInputForm.php");
include_once("store/templates/modules/admin/content/ProductsList.php");
include_once("components/SubmitShortcutScript.php");
include_once("store/utils/url/ProductURL.php");
include_once("components/Action.php");
include_once("pages/SparkPage.php");

if (URL::Current()->contains("editID")) {
    $config = BeanEditor::Configure(ProductsBean::class, ProductInputForm::class);

    //sites change the form (formClass) and add their own handling with TemplateConfig::WrapObserver()
    $config->observer = function (TemplateEvent $event) {
        if (!$event->isEvent(TemplateEvent::CONTENT_INITIALIZED)) return;
        $content = $event->getSource();
        if (!($content instanceof BeanEditor)) return;
        $editor = $content->editor();

        //new products: the insert date (the column has no default)
        $editor->getTransactor()->assignInsertValue("insert_date", new DBExpression("now()"));

        //stock amount changes: in-stock subscribers, back in stock list
        CheckStockState::Observe($editor);

        //Ctrl+S / Cmd+S saves
        new SubmitShortcutScript($editor->getForm()->getName());

        //an existing product: its page in a new tab - also when it is not on sale (the preview)
        $editID = (int)($_GET["editID"] ?? -1);
        if ($editID > 0) {
            $preview = new Action("Preview");
            $url = new ProductURL();
            $url->setProductID($editID);
            $url->setProductName((string)(new ProductsBean())->getValue($editID, "product_name"));
            $preview->setURL($url);
            $preview->setContents(tr("Preview"));
            $preview->setAttribute("target", "_blank");
            $preview->setTooltip(tr("Preview"));
            SparkPage::Instance()->getActions()->append($preview);
        }
    };
}
else {
    $config = BeanConfig::Factory();

    $config->contentClass = ProductsList::class;

    $config->clearNavigation = true;
}