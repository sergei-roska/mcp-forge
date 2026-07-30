<?php

namespace Drupal\other_module\Form;

use Drupal\Core\Form\ConfigFormBase;

/**
 * Deliberate short-name collision with Drupal\test_module\Form\SettingsForm.
 */
class SettingsForm extends ConfigFormBase {
    public function getFormId() {
        return 'other_module_settings';
    }

    protected function getEditableConfigNames() {
        return ['other_module.settings'];
    }

    public function buildForm(array $form, array &$form_state) {
        return parent::buildForm($form, $form_state);
    }
}
