<?php
include_once("store/beans/ProductCategoriesBean.php");
include_once("templates/content/BeanEditor.php");
include_once("store/beans/ProductCategoryBannersBean.php");
include_once("forms/BannerForm.php");
include_once("templates/content/BeanGallery.php");
Template::Condition( new BeanKeyCondition(new ProductCategoriesBean(), Module::PathURL("/store/categories"), array("category_name")) );

if (URL::Current()->contains("editID")) {

    $config = BeanEditor::Configure(ProductCategoryBannersBean::class, BannerForm::class);
    $config->useCondition = true;

    $config->observer = function(TemplateEvent $event) {
        if (!$event->isEvent(TemplateEvent::CONTENT_SETUP)) return;

        $content = $event->getSource();
        if (!($content instanceof BeanEditor)) throw new Exception("Incorrect event source - expected BeanEditor");

        $content->config()->title = tr("Banner").": " . Template::Condition()->getData("category_name");
    };
}
else {
    $config = BeanGallery::Configure(ProductCategoryBannersBean::class);
    $config->useCondition = true;

    $config->observer = function(TemplateEvent $event) {
        if (!$event->isEvent(TemplateEvent::CONTENT_SETUP)) return;

        $content = $event->getSource();
        if (!($content instanceof BeanGallery)) throw new Exception("Incorrect event source - expected BeanGallery");

        $content->config()->title = tr("Banners Gallery") . ": " . Template::Condition()->getData("category_name");

    };

}