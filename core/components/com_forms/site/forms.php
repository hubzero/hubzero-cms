<?php
/**
 * @package    hubzero-cms
 * @copyright  Copyright (c) 2005-2020 The Regents of the University of California.
 * @license    http://opensource.org/licenses/MIT MIT
 */

namespace Components\Forms\Site;

use Hubzero\Utility\Arr;
use Request;
use Document;

$componentPath = Component::path('com_forms');

// Expose the SurveyJS license key to formSetup.js. Meta tags are written
// before script tags in <head>, so the key is readable when it runs.
$surveyjsLicenseKey = trim((string) Component::params('com_forms')->get('surveyjs_license_key', ''));
if ($surveyjsLicenseKey !== '')
{
	Document::setMetaData('surveyjs-license-key', $surveyjsLicenseKey);
}
$defaultControllerName = 'forms';
$controllerName = Request::getCmd('controller', $defaultControllerName);
$controllerNameMap = [
	'admin' => 'formsAdmin',
	'emailRespondents' => 'respondentEmails',
	'feedComments' => 'feedComments',
	'fill' => 'formResponses',
	'forms' => 'forms',
	'tagResponses' => 'responseTags',
	'pages' => 'formPages',
	'queries' => 'queries',
	'responses' => 'formResponses',
	'steps' => 'formPrereqs',
	'usersPages' => 'usersFormPages',
	'usersSteps' => 'usersFormPrereqs'
];

$mappedName = Arr::getValue($controllerNameMap, $controllerName, $defaultControllerName);
$controllerPath = "$componentPath/site/controllers/$mappedName.php";

if (!file_exists($controllerPath))
{
	$controller = $defaultControllerName;
}

require_once "$componentPath/site/controllers/$mappedName.php";

$namespacedName = __NAMESPACE__ . "\\Controllers\\$mappedName";

$controller = new $namespacedName();
$controller->execute();
