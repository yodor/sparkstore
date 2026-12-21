<?php
include_once("store/beans/ContactAddressesBean.php");
include_once("store/forms/ContactAddressInputForm.php");
include_once("templates/content/BeanEditor.php");
include_once("templates/content/BeanList.php");
include_once("components/renderers/cells/BooleanCell.php");

if (URL::Current()->contains("editID")) {
    $config = BeanEditor::Configure(ContactAddressesBean::class, ContactAddressInputForm::class);
    $config->title = tr("Contact Address");
}
else {
    $config = BeanList::Configure(ContactAddressesBean::class);
    $config->title = tr("Contact Addresses");
    $config->listFields = array("city" => "City", "address" => "Address", "phone" => "Phone", "email" => "Email", "footer" => "Page footer");

    $config->observer = function (TemplateEvent $event) {
        if (!$event->isEvent(TemplateEvent::CONTENT_INITIALIZED)) return;
        $content = $event->getSource();
        if (!($content instanceof BeanList)) throw new Exception("Incorrect event source - expecting BeanList");
        $content->tableView()->setDefaultOrder(new OrderColumn("caID", OrderDirection::ASC));
        $content->tableView()->getColumn("footer")->setCellRenderer(new BooleanCell("Yes", "No"));
    };
}
