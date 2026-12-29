<?php

declare(strict_types=1);

namespace Modules\Backend\Models;

/**
 * Backward-compatible model alias for legacy Backend module consumers.
 *
 * The canonical tbl_settings implementation lives in App\Models\SettingModel.
 * Keep this class name available while old module references are migrated.
 */
class SettingAppModel extends \App\Models\SettingModel
{
}
