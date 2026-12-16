<?php
include_once("utils/ImageSizes.php");
include_once("templates/content/BeanEditor.php");
include_once("store/beans/ProductCategoriesBean.php");
include_once("store/forms/ProductCategoryInputForm.php");
include_once("templates/content/BeanTree.php");
include_once("components/NestedSetTreeView.php");
include_once("templates/TemplateBeanContent.php");

if (URL::Current()->contains("editID")) {
    $config = BeanEditor::Configure(ProductCategoriesBean::class, ProductCategoryInputForm::class);
}
else {
    $config = BeanTree::Configure(ProductCategoriesBean::class);
    $config->title = tr("Categories");

    $config->listFields = array("category_name"=>"Category Name");

    $config->observer = function(TemplateEvent $event)  {
        if (!$event->isEvent(TemplateEvent::CONTENT_INITIALIZED)) return;

        $source = $event->getSource();
        if (!($source instanceof BeanTree)) throw new Exception("Incorrect event source - expecting BeanTree");

        $item = $source->treeView()->getItemRenderer();
        if (!($item instanceof TextTreeItem)) throw new Exception("TreeView item renderer is not TextTreeItem");

        $treeView = $source->treeView();
        $treeView->setBranchRenderMode(NestedSetTreeView::MODE_BRANCHES_UNFOLDED);

        $iterator = $source->getIterator();
        $iterator->stmt->alias("(SELECT pcp.pcpID FROM product_category_photos pcp WHERE pcp.catID = node.catID ORDER BY pcp.position ASC LIMIT 1)", " pcpID ");

        $si = new StorageItem(-1, "ProductCategoryPhotosBean");
        $si->setName("pcpID");
//
        $item->icon()->setStorageItem($si);
        $item->icon()->setPhotoSize(0, ImageSize::Tiny);

        $bannersAction = TemplateBeanContent::CreateAction("banners", tr("Banners Gallery"), "banners");
        $bannersAction->getURL()->add(new DataParameter("catID", $source->getBean()->key()));
        $item->getActions()->append($bannersAction);

    };

    $config->clearNavigation = true;
}