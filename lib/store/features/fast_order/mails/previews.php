<?php
/**
 * The mail of the fast order for the admin preview (MailPreviews) - the first product of the store
 */
include_once("store/features/fast_order/mailers/FastOrderAdminMailer.php");
include_once("store/mailers/StoreMailSamples.php");
include_once("store/features/fast_order/forms/FastOrderProductForm.php");
include_once("store/utils/SellableItem.php");
include_once("mailers/MailPreviews.php");

MailPreviews::SetAddress("fast_orders", tr("Fast orders"), (string)Spark::Get(StoreConfig::ORDER_EMAIL),
    tr("Orders > Settings (a shop) or Content > Config > Enquiries (a catalog): 'Email (For receiving orders)', else config/store.php: ORDER_EMAIL"));

return array(
    "fast_order_admin" => array(tr("Fast order - to the shop"), function () : Mailer {
        $form = new FastOrderProductForm();
        $form->getInput("fullname")->setValue("Ivan Petrov");
        $form->getInput("phone")->setValue("0888 123 456");
        //an order chooses a value of each option - the preview the first ones
        $item = SellableItem::Load(StoreMailSamples::FirstProduct());
        foreach ($item->getVariantNames() as $name) {
            $variant = $item->getVariant($name);
            $values = $variant->getParameters();
            if (count($values) > 0) $variant->setSelected((string)$values[0]);
        }
        return new FastOrderAdminMailer($form, $item);
    }),
);
