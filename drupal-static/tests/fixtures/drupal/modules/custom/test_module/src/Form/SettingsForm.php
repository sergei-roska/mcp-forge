<?php

namespace Drupal\test_module\Form;

use Drupal\Core\Form\ConfigFormBase;

class SettingsForm extends ConfigFormBase {
    public function getFormId() {
        return 'test_module_settings';
    }

    protected function getEditableConfigNames() {
        return ['test_module.settings'];
    }

    public function buildForm(array $form, array &$form_state) {
        return parent::buildForm($form, $form_state);
    }
}
