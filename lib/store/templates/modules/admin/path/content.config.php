<?php
include_once("store/forms/SparkStoreConfigForm.php");
include_once("templates/content/ConfigEditor.php");

$config = ConfigEditor::Configure("store_config", SparkStoreConfigForm::class);
$config->title = tr("Store configuration");
$config->clearNavigation = true;

//the sections of the configuration as tabs - one Save for all of them
$config->observer = function(TemplateEvent $event) {
    if (!$event->isEvent(TemplateEvent::CONTENT_INITIALIZED)) return;
    $content = $event->getSource();
    if ($content instanceof ConfigEditor) $content->formRenderer()->setGroupTabs(true);
};
