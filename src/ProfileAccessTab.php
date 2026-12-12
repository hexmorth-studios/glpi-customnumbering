<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use CommonGLPI;
use Html;
use Profile;
use Session;

final class ProfileAccessTab extends CommonGLPI
{
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        return $item instanceof Profile && $item->can($item->getID(), READ) ? 'Custom Numbering' : '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Profile) {
            return false;
        }
        $item->check($item->getID(), READ);
        $canEdit = $item->can($item->getID(), UPDATE);
        if ($canEdit) {
            echo '<form method="post" action="' . htmlescape(Profile::getFormURL()) . '">';
        }
        $item->displayRightsChoiceMatrix([
            ['field' => AdminAccess::OPERATIONS, 'rights' => [READ => __('Read')], 'label' => 'Custom Numbering operations'],
            ['field' => AdminAccess::MANAGE_SERIES, 'rights' => [UPDATE => __('Update')], 'label' => 'Reset Numbering and Start New Series'],
            ['field' => AdminAccess::HISTORICAL, 'rights' => [UPDATE => __('Update')], 'label' => 'Historical Numbering'],
            ['field' => AdminAccess::AUDIT, 'rights' => [READ => __('Read')], 'label' => 'Custom Numbering audit logs'],
        ], ['title' => 'Custom Numbering', 'canedit' => $canEdit]);
        echo '<p class="text-muted">Access also requires a recursive assignment at the root entity.</p>';
        if ($canEdit) {
            echo '<input type="hidden" name="id" value="' . (int) $item->getID() . '">';
            echo '<button class="btn btn-primary" name="update" value="1">' . __s('Save') . '</button>';
            Html::closeForm();
        }

        return true;
    }

    public static function getMenuContent()
    {
        foreach (['configuration', 'operations', 'audit'] as $tab) {
            if (Session::getCurrentInterface() === 'central' && AdminAccess::allowed($tab)) {
                return ['title' => 'Custom Numbering', 'page' => AdminAccess::url(), 'icon' => 'ti ti-hash'];
            }
        }
        return false;
    }
}
