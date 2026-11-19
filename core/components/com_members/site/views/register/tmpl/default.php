<?php

/**
 * @package    hubzero-cms
 * @copyright  Copyright © 2005-2026 Purdue University. All Rights Reserved.
 * @license    http://opensource.org/licenses/MIT MIT
 */

// No direct access
defined('_HZEXEC_') or die();

/**
 * What this template is given.
 *
 * @var \Hubzero\Component\View&object{
 *     existingAccount: array{email: string}|null,
 *     fields: mixed,
 *     isSelf: mixed,
 *     linkHint: array{provider: string, url: string}|null,
 *     password_rules: mixed,
 *     registration: mixed,
 *     registrationCAPTCHA: mixed,
 *     registrationConfirmEmail: mixed,
 *     registrationConfirmPassword: mixed,
 *     registrationEmail: mixed,
 *     registrationFullname: mixed,
 *     registrationOptIn: mixed,
 *     registrationPassword: mixed,
 *     registrationTOU: mixed,
 *     registrationUsername: mixed,
 *     showMissing: mixed,
 *     sitename: mixed,
 *     xregistration: mixed,
 * } $this
 */

use Components\Members\Models\Profile\Field;
use Hubzero\Facades\Component;
use Hubzero\Facades\Event;
use Hubzero\Facades\Html;
use Hubzero\Facades\Lang;
use Hubzero\Facades\Plugin;
use Hubzero\Facades\Request;
use Hubzero\Facades\Route;
use Hubzero\Facades\User;
use Hubzero\Utility\Sanitize;
use Hubzero\Utility\Str;

$this
     ->css('register')
     ->js('register');

// get return url
$form_redirect = '';
if ($form_redirect = Request::getString('return', '', 'get')) {
    // urldecode is due to round trip XSS protection added to this field, see ticket 1411
    $form_redirect = urldecode($form_redirect);
}
$current = Request::path();
// The registration page is no place to come back to: after confirming, a
// signed-in member sent there was told that only guests may register. With no
// return, confirmation goes to the configured page instead.
if (!$form_redirect && !preg_match('#^/(members/)?register(/|$)#', $current)) {
    $form_redirect = Request::current();
}
?>
<header id="content-header">
    <h2><?php echo Lang::txt('COM_MEMBERS_REGISTER_' . strtoupper((string) $this->task)); ?></h2>
</header><!-- / #content-header -->

<section class="main section">

    <?php
    switch ($this->task) {
        case 'update':
            if (!empty($this->linkHint)) {
                // The email shown is only ever the one the identity provider
                // asserted (see Helpers\ExistingAccount::matches())
                $linkSitename = $this->escape($this->sitename);
                $linkProvider = $this->escape($this->linkHint['provider']);

                if (!empty($this->existingAccount)) {
                    $linkEmail   = $this->escape($this->existingAccount['email']);
                    $linkMessage = Lang::txt(
                        'COM_MEMBERS_REGISTER_EXISTING_ACCOUNT_FOUND',
                        $linkSitename,
                        $linkEmail,
                        $linkProvider,
                    );
                    $linkClass = 'info';
                } else {
                    $linkMessage = Lang::txt(
                        'COM_MEMBERS_REGISTER_EXISTING_ACCOUNT_HINT',
                        $linkSitename,
                        $linkProvider,
                    );
                    $linkClass = 'help';
                }
                ?>
                <div class="<?php echo $linkClass; ?>">
                    <p><?php echo $linkMessage; ?></p>
                    <p class="submit">
                        <a href="<?php echo $this->escape($this->linkHint['url']); ?>" class="btn">
                            <?php echo Lang::txt('COM_MEMBERS_REGISTER_EXISTING_ACCOUNT_SIGN_IN'); ?>
                        </a>
                    </p>
                    <p><?php echo Lang::txt('COM_MEMBERS_REGISTER_EXISTING_ACCOUNT_FORGOT'); ?></p>
                </div>
                <?php
            }

            if (!empty($this->xregistration->missing)) {
                ?>
                <div class="help">
                    <?= $this->sitename ?> requires additional registration information before your account can be
                        used.<br />
                    All fields marked <span class="required">required</span> must be filled in.
                </div>
                <?php
            }

            if (!Request::getBool('update', false, 'post')) {
                $this->set('showMissing', false);

                // First display, before the user has submitted: show the plain
                // "required" markers on the fields but no error state at all —
                // neither the per-field red highlighting (_invalid) nor the
                // "Please correct the indicated fields" summary box (_missing).
                // Those only appear once they've actually submitted an
                // incomplete form (i.e. the 'update' POST var is present).
                $this->xregistration->invalid = [];
                $this->xregistration->missing = [];
            }
            break;

        case 'edit':
            if ($this->isSelf) {
                ?>
                <div class="help">
                    <h4>How do I change my password?</h4>
                    <?php
                    $changepasswordUrl = Route::url(
                        'index.php?option=com_members&id=' . User::get('id') . '&task=changepassword',
                    );
                    ?>
                    <p>Passwords can be changed with <a href="<?= $changepasswordUrl ?>"
                        title="Change password form">this form</a>.</p>
                </div>
                <?php
            }
            break;

        case 'proxycreate':
            ?>
            <div class="help">
                <h4>Proxy Account Creation Instructions</h4>
                <p>
                    Simply fill out the form below and an account will be created for that person.
                    You will then be shown the basic text of an email which you <strong>MUST</strong> then copy
                    and paste and send to that person. This email will provide them with the initial password
                    set for them below as well as their email confirmation link. You may add any other information
                    that you deem appropriate, including contributed resources or the reason for their account.
                </p>
            </div>
            <?php
            break;

        default:
            break;
    }
    ?>

    <form method="post" id="hubForm">

        <?php
        if ($this->task == 'create' && empty($this->xregistration->invalid) && empty($this->xregistration->missing)) {
            $this->css('providers.css', 'com_login');

            // Check to see if third party auth plugins are enabled
            Plugin::import('authentication');
            $plugins        = Plugin::byType('authentication');
            $authenticators = [];

            foreach ($plugins as $p) {
                if ($p->name != 'hubzero') {
                    $pparams = new \Hubzero\Config\Registry($p->params);
                    $display = $pparams->get('display_name', ucfirst($p->name));
                    $authenticators[] = [
                        'name'    => $p->name,
                        'display' => $display,
                    ];
                }
            }

            // There are third party plugins, so show them on the registration form
            $provider_html = "";
            foreach ($authenticators as $a) {
                $authClass = 'Plugins\\Authentication\\' . ucfirst($a['name']) . '\\' . ucfirst($a['name']);
                if (!class_exists($authClass)) {
                    continue;
                }
                $refl = new \ReflectionClass($authClass);
                if ($refl->hasMethod('onRenderOption')) {
                    $html = $refl->getMethod('onRenderOption')->invoke(null);
                    $provider_html .= is_array($html) ? implode("\n", $html) : $html;
                } else {
                    $provider_html .= '<a class="' . $a['name'] . ' account" href="'
                        . Route::url('index.php?option=com_users&view=login&authenticator=' . $a['name']) . '">';
                    $provider_html .= '<div class="signin">'
                        . Lang::txt('COM_MEMBERS_LOGIN_SIGN_IN_WITH_METHOD', $a['display']) . '</div>';
                    $provider_html .= '</a>';
                }
            }

            if (!empty($provider_html)) {
                ?>
                <div class="explaination">
                    <p class="info">You can choose to log in via one of these services, and we'll help you fill in the
                        info below!</p>
                    <p>Already have an account? <a
                        href="<?= Route::url('index.php?option=com_login') ?>">Log in here.</a></p>
                </div>
                <fieldset>
                    <legend>Connect With</legend>
                    <div id="providers" class="auth">
                        <?php
                            echo $provider_html;
                        ?>
                    </div>
                </fieldset>
                <div class="clear"></div>
                <?php
            }
        }
        ?>

        <?php
        $emailusers = User::oneByEmail($this->registration['email'])->get('id');

        if (($this->task == 'create' || $this->task == 'proxycreate') && $emailusers) { ?>
            <div class="error">
                <p>The email address "<?= $this->escape($this->registration['email']) ?>" is already registered. If you
                    have lost or forgotten this <?= $this->sitename ?> login information, we can help you recover
                    it:</p>
                <p class="submit"><a href="<?= Route::url('index.php?option=com_members&task=remind') ?>"
                    class="btn btn-danger">Email Existing Account Information</a>
                <p>If you are aware you already have another account registered to this email address, and are
                    requesting another account because you need more resources, <?= $this->sitename ?> would be happy to
                    work with you to raise your resource limits instead:</p>
                <p class="submit"><a
                    href="<?= Route::url('index.php?option=com_support&controller=tickets&task=new') ?>"
                    class="btn btn-danger">Submit Request to Raise Existing Limits</a></p>
            </div>
        <?php } ?>

        <?php if (!empty($this->xregistration->invalid) || !empty($this->xregistration->missing)) : ?>
            <div class="error">
                Please correct the indicated invalid fields in the form below.

                <?php if ($this->showMissing && !empty($this->xregistration->missing)) : ?>
                    <?php if ($this->task == 'update') : ?>
                        <br />We are missing some vital information regarding your account! Please confirm the
                            information below so we can better serve you. Thank you!
                    <?php else : ?>
                        <br />Missing required information:
                    <?php endif; ?>
                    <ul>
                        <?php foreach ($this->xregistration->missing as $miss) : ?>
                            <li><?php echo $miss; ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php
        // Login information
        if (
            $this->registrationUsername != Field::STATE_HIDDEN
            || $this->registrationPassword != Field::STATE_HIDDEN
        ) { ?>
            <div class="explaination">
                <p><?php echo Lang::txt('COM_MEMBERS_REGISTER_CANNOT_CHANGE_USERNAME'); ?></p>

                <?php if ($this->task == 'create' || $this->task == 'proxycreate') { ?>
                    <p><?php echo Lang::txt('COM_MEMBERS_REGISTER_PASSWORD_CHANGE_HINT'); ?></p>
                <?php } ?>
            </div>

            <fieldset>
                <legend><?php echo Lang::txt('COM_MEMBERS_REGISTER_LOGIN_INFORMATION'); ?></legend>

                    <?php if ($this->registrationUsername == Field::STATE_READONLY) { ?>
                        <div class="form-group">
                            <label for="userlogin">
                                <?php echo Lang::txt('COM_MEMBERS_REGISTER_USER_LOGIN'); ?><br />
                                <?php echo $this->escape($this->registration['login']); ?>
                                <input name="login" id="userlogin" class="form-control" type="hidden"
                                    value="<?= $this->escape($this->registration['login']) ?>" />
                            </label>
                        </div>
                    <?php } elseif ($this->registrationUsername != Field::STATE_HIDDEN) { ?>
                        <div class="form-group">
                            <label for="userlogin"
                                <?= !empty($this->xregistration->invalid['login']) ? 'class="fieldWithErrors"' : '' ?>>
                                <?php
                                $formRequiredText = $this->registrationUsername == Field::STATE_REQUIRED
                                    ? '<span class="required">'
                                        . Lang::txt('COM_MEMBERS_REGISTER_FORM_REQUIRED')
                                        . '</span>'
                                    : '';
                                ?>
                                <?= Lang::txt('COM_MEMBERS_REGISTER_USER_LOGIN') ?> <?= $formRequiredText ?>
                                <?php
                                $fieldValue = $this->escape($this->registration['login']);
                                $ariaRequiredAttr = ($this->registrationUsername == Field::STATE_REQUIRED)
                                    ? ' required aria-required="true"'
                                    : '';
                                $ariaInvalidAttr = !empty($this->xregistration->invalid['login'])
                                    ? ' aria-invalid="true"'
                                    : '';
                                ?>
                                <input name="login" id="userlogin" class="form-control" type="text" maxlength="32"
                                    value="<?= $fieldValue ?>"<?= $ariaRequiredAttr ?><?= $ariaInvalidAttr ?>
                                    aria-describedby="usernameHint" />
                                <p class="hint"
                                    id="usernameHint"><?= Lang::txt('COM_MEMBERS_REGISTER_USERNAME_HINT') ?></p>
                                <?= !empty($this->xregistration->invalid['login'])
                                    ? '<span class="error" role="alert">' . $this->xregistration->invalid['login']
                                        . '</span>'
                                    : '' ?>
                            </label>
                        </div>
                    <?php } ?>

                <?php if ($this->registrationPassword != Field::STATE_HIDDEN) { ?>
                        <div class="grid">
                            <?php
                            $spanSuffix = $this->registrationConfirmPassword != Field::STATE_HIDDEN ? '6' : '12';
                            ?>
                            <div class="col span<?= $spanSuffix ?>">
                                <div class="form-group">
                                    <?php
                                    $classAttr = !empty($this->xregistration->invalid['password'])
                                            && !is_array($this->xregistration->invalid['password'])
                                        ? ' class="fieldWithErrors"'
                                        : '';
                                    ?>
                                    <label for="password"<?= $classAttr ?>>
                                        <?php
                                        $formRequiredText = $this->registrationPassword == Field::STATE_REQUIRED
                                            ? '<span class="required">'
                                                . Lang::txt('COM_MEMBERS_REGISTER_FORM_REQUIRED') . '</span>'
                                            : '';
                                        ?>
                                        <?= Lang::txt('COM_MEMBERS_REGISTER_PASSWORD') ?> <?= $formRequiredText ?>
                                        <?php
                                        $ariaRequiredAttr = ($this->registrationPassword == Field::STATE_REQUIRED)
                                            ? ' required aria-required="true"'
                                            : '';
                                        $ariaInvalidAttr = !empty($this->xregistration->invalid['password'])
                                            ? ' aria-invalid="true"'
                                            : '';
                                        ?>
                                        <input name="password" id="password" class="form-control" type="password"
                                            value="<?= $this->escape($this->registration['password']) ?>"
                                            autocomplete="off"<?= $ariaRequiredAttr ?><?= $ariaInvalidAttr ?>
                                            aria-describedby="passrules" />
                                        <?php
                                        echo !empty($this->xregistration->invalid['password'])
                                                && !is_array($this->xregistration->invalid['password'])
                                            ? '<span class="error" role="alert">'
                                                . $this->xregistration->invalid['password'] . '</span>'
                                            : ''; ?>
                                    </label>
                                </div>
                            </div>
                            <?php if ($this->registrationConfirmPassword != Field::STATE_HIDDEN) { ?>
                                <div class="col span6 omega">
                                    <div class="form-group">
                                        <?php
                                        $classAttr = !empty($this->xregistration->invalid['confirmPassword'])
                                            ? ' class="fieldWithErrors"'
                                            : '';
                                        ?>
                                        <label for="password2"<?= $classAttr ?>>
                                            <?php
                                            $requiredMark = $this->registrationConfirmPassword == Field::STATE_REQUIRED
                                                ? '<span class="required">'
                                                    . Lang::txt('COM_MEMBERS_REGISTER_FORM_REQUIRED')
                                                    . '</span>'
                                                : '';
                                            ?>
                                            <?= Lang::txt('COM_MEMBERS_REGISTER_CONFIRM_PASSWORD') ?>
                                            <?= $requiredMark ?>
                                            <?php
                                            $ariaRequiredAttr = (
                                                $this->registrationConfirmPassword == Field::STATE_REQUIRED
                                            )
                                                ? ' required aria-required="true"'
                                                : '';
                                            $ariaInvalidAttr = !empty($this->xregistration->invalid['confirmPassword'])
                                                ? ' aria-invalid="true"'
                                                : '';
                                            ?>
                                            <input name="password2" class="form-control" id="password2" type="password"
                                                value="<?= $this->escape($this->registration['confirmPassword']) ?>"
                                                autocomplete="off"<?= $ariaRequiredAttr ?><?= $ariaInvalidAttr ?> />
                                            <?= !empty($this->xregistration->invalid['confirmPassword'])
                                                ? '<span class="error" role="alert">'
                                                    . $this->xregistration->invalid['confirmPassword'] . '</span>'
                                                : '' ?>
                                        </label>
                                    </div>
                                </div>
                            <?php } ?>
                        </div>
                        <?php if (count($this->password_rules) > 0) { ?>
                            <div class="grid">
                                <ul id="passrules">
                                    <?php
                                    foreach ($this->password_rules as $rule) {
                                        if (!empty($rule)) {
                                            $err = '';
                                            if (
                                                !empty($this->xregistration->invalid['password'])
                                                && is_array($this->xregistration->invalid['password'])
                                            ) {
                                                $err = in_array($rule, $this->xregistration->invalid['password']);
                                            }

                                            echo '<li' . ($err ? ' class="error"' : ' class="empty"') . '>' . $rule
                                                . '</li>' . "\n";
                                        }
                                    }
                                    if (
                                        !empty($this->xregistration->invalid['password'])
                                        && is_array($this->xregistration->invalid['password'])
                                    ) {
                                        foreach ($this->xregistration->invalid['password'] as $msg) {
                                            if (!in_array($msg, $this->password_rules)) {
                                                echo '<li class="error">' . $msg . '</li>' . "\n";
                                            }
                                        }
                                    }
                                    ?>
                                </ul>
                            </div>
                        <?php } ?>
                <?php } ?>
            </fieldset>
            <div class="clear"></div>
        <?php } ?>

        <?php
        if (
            $this->registrationFullname != Field::STATE_HIDDEN || $this->registrationEmail != Field::STATE_HIDDEN
        ) { ?>
            <div class="explaination">
                <?php if ($this->task == 'create') { ?>
                    <p><?php echo Lang::txt('COM_MEMBERS_REGISTER_ACTIVATION_EMAIL_HINT'); ?></p>
                <?php } ?>
                <p><?php echo Lang::txt('COM_MEMBERS_REGISTER_PRIVACY_HINT'); ?></p>
            </div>

            <fieldset>
                <legend><?php echo Lang::txt('COM_MEMBERS_REGISTER_CONTACT_INFORMATION'); ?></legend>

                <?php if ($this->registrationFullname != Field::STATE_HIDDEN) { ?>
                    <?php
                    $required = ($this->registrationFullname == Field::STATE_REQUIRED)
                        ? '<span class="required">' . Lang::txt('COM_MEMBERS_REGISTER_FORM_REQUIRED') . '</span>'
                        : '';
                    $message = (!empty($this->xregistration->invalid['name']))
                        ? '<p class="error">' . $this->xregistration->invalid['name'] . '</p>'
                        : '';
                    $fieldclass = ($message) ? ' class="fieldWithErrors"' : '';

                    $givenName  = '';
                    $middleName = '';
                    $surname    = '';

                    $bits = explode(' ', $this->registration['name'] == null ? '' : $this->registration['name']);
                    $surname = array_pop($bits);
                    if (count($bits) >= 1) {
                        $givenName = array_shift($bits);
                    }
                    if (count($bits) >= 1) {
                        $middleName = implode(' ', $bits);
                    }
                    ?>
                    <div class="grid">
                        <div class="col span4">
                            <div class="form-group">
                                <label for="first-name"<?php echo $fieldclass; ?>>
                                    <?php echo Lang::txt('COM_MEMBERS_REGISTER_FIRST_NAME'); ?> <?php echo $required; ?>
                                    <?php
                                    $fieldValue = $this->escape(Sanitize::cleanProperName($givenName));
                                    $nameAttrs = $this->registrationFullname == Field::STATE_REQUIRED
                                        ? ' required aria-required="true"'
                                        : '';
                                    $nameAttrs .= $this->registrationFullname == Field::STATE_READONLY
                                        ? ' readonly'
                                        : '';
                                    $nameAttrs .= !empty($this->xregistration->invalid['name'])
                                        ? ' aria-invalid="true"'
                                        : '';
                                    ?>
                                    <input type="text" class="form-control" name="name[first]" id="first-name"
                                        value="<?= $fieldValue ?>"<?= $nameAttrs ?> />
                                </label>
                            </div>
                        </div>
                        <div class="col span4">
                            <div class="form-group">
                                <label for="middle-name">
                                    <?php echo Lang::txt('COM_MEMBERS_REGISTER_MIDDLE_NAME'); ?>
                                    <?php
                                    $fieldValue = $this->escape(
                                        Sanitize::cleanProperName($middleName),
                                    );
                                    $readonlyAttr = ($this->registrationFullname == Field::STATE_READONLY)
                                        ? ' readonly'
                                        : '';
                                    ?>
                                    <input type="text" class="form-control" name="name[middle]" id="middle-name"
                                        value="<?= $fieldValue ?>"<?= $readonlyAttr ?> />
                                </label>
                            </div>
                        </div>
                        <div class="col span4 omega">
                            <div class="form-group">
                                <label for="last-name"<?php echo $fieldclass; ?>>
                                    <?php echo Lang::txt('COM_MEMBERS_REGISTER_LAST_NAME'); ?> <?php echo $required; ?>
                                    <?php
                                    $fieldValue = $this->escape(Sanitize::cleanProperName($surname));
                                    $nameAttrs = $this->registrationFullname == Field::STATE_REQUIRED
                                        ? ' required aria-required="true"'
                                        : '';
                                    $nameAttrs .= $this->registrationFullname == Field::STATE_READONLY
                                        ? ' readonly'
                                        : '';
                                    $nameAttrs .= !empty($this->xregistration->invalid['name'])
                                        ? ' aria-invalid="true"'
                                        : '';
                                    ?>
                                    <input type="text" class="form-control" name="name[last]" id="last-name"
                                        value="<?= $fieldValue ?>"<?= $nameAttrs ?> />
                                </label>
                            </div>
                        </div>
                    </div>
                    <?= ($message)
                        ? str_replace('<p class="error">', '<p class="error" role="alert">', $message) . "\n"
                        : '' ?>
                <?php } ?>

                <?php
                if (
                    $this->registrationEmail != Field::STATE_HIDDEN
                    || $this->registrationConfirmEmail != Field::STATE_HIDDEN
                ) { ?>
                    <div class="grid">
                        <?php if ($this->registrationEmail != Field::STATE_HIDDEN) { ?>
                            <div class="col span6">
                                <div class="form-group">
                                    <?php
                                    $classAttr = !empty($this->xregistration->invalid['email'])
                                        ? ' class="fieldWithErrors"'
                                        : '';
                                    ?>
                                    <label for="email"<?= $classAttr ?>>
                                        <?php
                                        $formRequiredText = $this->registrationEmail == Field::STATE_REQUIRED
                                            ? '<span class="required">'
                                                . Lang::txt('COM_MEMBERS_REGISTER_FORM_REQUIRED') . '</span>'
                                            : '';
                                        ?>
                                        <?= Lang::txt('COM_MEMBERS_REGISTER_VALID_EMAIL') ?> <?= $formRequiredText ?>
                                        <?php
                                        $fieldValue = $this->escape($this->registration['email']);
                                        $ariaRequiredAttr = ($this->registrationEmail == Field::STATE_REQUIRED)
                                            ? ' required aria-required="true"'
                                            : '';
                                        $ariaInvalidAttr = !empty($this->xregistration->invalid['email'])
                                            ? ' aria-invalid="true"'
                                            : '';
                                        ?>
                                        <input class="form-control" name="email" id="email" type="email"
                                            value="<?= $fieldValue ?>"<?= $ariaRequiredAttr ?><?= $ariaInvalidAttr ?> />
                                        <?= !empty($this->xregistration->invalid['email'])
                                            ? '<span class="error" role="alert">'
                                                . $this->xregistration->invalid['email'] . '</span>'
                                            : '' ?>
                                    </label>
                                </div>
                            </div>
                        <?php } ?>
                        <?php if ($this->registrationConfirmEmail != Field::STATE_HIDDEN) { ?>
                            <div class="col span6 omega">
                                <?php
                                if (!empty($this->xregistration->invalid['email'])) {
                                    $registration = $this->registration;
                                    $registration['confirmEmail'] = '';
                                    $this->set('registration', $registration);
                                }
                                ?>
                                <div class="form-group">
                                    <?php
                                    $classAttr = !empty($this->xregistration->invalid['confirmEmail'])
                                        ? ' class="fieldWithErrors"'
                                        : '';
                                    ?>
                                    <label for="email2"<?= $classAttr ?>>
                                        <?php
                                        $formRequiredText = ($this->registrationConfirmEmail == Field::STATE_REQUIRED)
                                            ? '<span class="required">'
                                                . Lang::txt('COM_MEMBERS_REGISTER_FORM_REQUIRED') . '</span>'
                                            : '';
                                        ?>
                                        <?= Lang::txt('COM_MEMBERS_REGISTER_CONFIRM_EMAIL') ?> <?= $formRequiredText ?>
                                        <?php
                                        $fieldValue = $this->escape($this->registration['confirmEmail']);
                                        $ariaRequiredAttr = ($this->registrationConfirmEmail == Field::STATE_REQUIRED)
                                            ? ' required aria-required="true"'
                                            : '';
                                        $ariaInvalidAttr = !empty($this->xregistration->invalid['confirmEmail'])
                                            ? ' aria-invalid="true"'
                                            : '';
                                        ?>
                                        <input class="form-control" name="email2" id="email2" type="email"
                                            value="<?= $fieldValue ?>"<?= $ariaRequiredAttr ?><?= $ariaInvalidAttr ?> />
                                        <?= !empty($this->xregistration->invalid['confirmEmail'])
                                            ? '<span class="error" role="alert">'
                                                . $this->xregistration->invalid['confirmEmail'] . '</span>'
                                            : '' ?>
                                    </label>
                                </div>
                            </div>
                        <?php } ?>
                    </div>

                    <?php if ($this->registrationEmail != Field::STATE_HIDDEN) { ?>
                        <?php if ($this->task == 'proxycreate') { ?>
                            <p class="warning">Important! The user <strong>MUST</strong> click on the email confirmation
                                link that you will send them in order for them to start using the account you have
                                created for them.</p>
                        <?php } elseif ($this->task == 'create') { ?>
                            <?php
                            $usersConfig    = Component::params('com_members');
                            $useractivation = $usersConfig->get('useractivation', 1);
                            if ($useractivation != 0) { ?>
                                <p class="warning">
                                    <?= Lang::txt(
                                        'COM_MEMBERS_REGISTER_YOU_MUST_CONFIRM_EMAIL',
                                        Str::obfuscate(Config::get('mailfrom')),
                                    ) ?>
                                </p>
                            <?php } ?>
                        <?php } else { ?>
                            <p class="warning">Important! If you change your e-mail address you <strong>must</strong>
                                confirm receipt of the confirmation e-mail from
                                <?= Str::obfuscate(Config::get('mailfrom')) ?> in order to re-activate your account.</p>
                        <?php } ?>
                    <?php } ?>
                <?php } ?>
            </fieldset>
            <div class="clear"></div>
        <?php } ?>

        <?php
        // Convert to XML so we can use the Form processor
        $xml = Field::toXml($this->fields, 'create');

        // Gather data to pass to the form processor
        $data = new Hubzero\Config\Registry();

        // Create a new form
        Hubzero\Form\Form::addFieldPath(Component::path('com_members') . DS . 'models' . DS . 'fields');

        $form = new Hubzero\Form\Form('profile', ['control' => 'profile']);
        $form->load($xml);
        $form->bind($data);

        $scripts = [];
        $toggle = [];

        if ($this->fields->count() > 0) : ?>
            <fieldset>
                <legend><?php echo Lang::txt('COM_MEMBERS_REGISTER_LEGEND_PERSONAL_INFO'); ?></legend>

                <?php foreach ($this->fields as $field) : ?>
                    <?php

                    // Add in class for JS selector to conditionally retrieve
                    // data from RoR Api based on members option 'rorApi'
                    $rorApiBoolean = Component::params('com_members')->get('rorApi');
                    if (
                        strtolower($field->get('name')) == "profile[organization]"
                        && strtolower($field->get('type')) == "text"
                        && $rorApiBoolean
                    ) {
                        echo "<span class='hidden rorApiAvailable'></span>";
                    }

                    $formfield = $form->getField($field->get('name'));

                    if ($field->options->count()) {
                        $i = 0;
                        $hasEvents = false;
                        $opts = [];
                        $hide = [];

                        foreach ($field->options as $option) {
                            $opts[] = '#' . $formfield->id . $i;

                            $i++;

                            if (!$option->get('dependents')) {
                                continue;
                            }

                            $events = json_decode($option->get('dependents'));
                            $option->set('dependents', $events);

                            if (empty($events)) {
                                continue;
                            }

                            $hasEvents = true;
                        }

                        if ($hasEvents) {
                            if ($field->get('type') == 'dropdown') {
                                $scripts[] = '	$("#' . $formfield->id . '").on("change", function(e){';
                            } else {
                                $scripts[] = '	$("' . implode(',', $opts) . '").on("change", function(e){';
                            }
                        }

                        $i = 0;
                        foreach ($field->options as $option) {
                            if (!$option->get('dependents')) {
                                continue;
                            }

                            $events = $option->get('dependents');

                            if ($field->get('type') == 'dropdown') {
                                $scripts[] = '		if ($(this).val() == "'
                                    . ($option->value ? $option->value : $option->label) . '") {';
                                $show = [];
                                foreach ($events as $s) {
                                    $show[] = '#input-' . $s;
                                }
                                $hide = array_merge($hide, $show);
                                $scripts[] = '			$("' . implode(', ', $show) . '").show();';
                                $scripts[] = '		} else {';
                                $scripts[] = '			$("' . implode(', ', $show) . '").hide();';
                                $scripts[] = '		}';

                                $toggle[] = '	if ($("#profile_' . $field->get('name') . '").val() == "'
                                    . ($option->value ? $option->value : $option->label) . '") {';
                                $toggle[] = '		$("' . implode(', ', $show) . '").show();';
                                $toggle[] = '	} else {';
                                $toggle[] = '		$("' . implode(', ', $show) . '").hide();';
                                $toggle[] = '	}';
                            } else {
                                $scripts[] = '		if ($(this).is(":checked") && $(this).val() == "'
                                    . ($option->value ? $option->value : $option->label) . '") {';
                                $show = [];
                                foreach ($events as $s) {
                                    $show[] = '#input-' . $s;
                                }
                                $hide = array_merge($hide, $show);
                                $scripts[] = '			$("' . implode(', ', $show) . '").show();';
                                $scripts[] = '		} else {';
                                $scripts[] = '			$("' . implode(', ', $show) . '").hide();';
                                $scripts[] = '		}';

                                $toggle[] = '	if ($("#profile_' . $field->get('name') . $i
                                    . '").is(":checked") && $("#profile_' . $field->get('name') . $i . '").val() == "'
                                    . ($option->value ? $option->value : $option->label) . '") {';
                                $toggle[] = '		$("' . implode(', ', $show) . '").show();';
                                $toggle[] = '	} else {';
                                $toggle[] = '		$("' . implode(', ', $show) . '").hide();';
                                $toggle[] = '	}';
                            }

                            $i++;
                        }

                        if ($hasEvents) {
                            $scripts[] = '	});';
                            //$scripts[] = '    $("' . implode(', ', $hide) . '").hide();';
                            $scripts[] = implode("\n", $toggle);
                        }
                    }

                    if ($value = $field->get('default_value')) {
                        $formfield->setValue($value);
                    }
/*
                    if ($value = $field->get('placeholder'))
                    {
                        $formfield->setValue($value);
                    }
*/
                    if (isset($this->registration['_profile'][$field->get('name')])) {
                        $formfield->setValue($this->registration['_profile'][$field->get('name')]);
                    }

                    $errors = (!empty($this->xregistration->invalid[$field->get('name')]))
                        ? '<span class="error" role="alert">' . $this->xregistration->invalid[$field->get('name')]
                            . '</span>'
                        : '';
                    ?>
                    <div class="form-group<?= $errors ? ' fieldWithErrors' : '' ?>"
                        id="input-<?= $this->escape($field->get('name')) ?>">
                        <?php
                        echo $formfield->label;
                        echo $formfield->input;
                        echo $errors;
                        ?>
                    </div>
                <?php endforeach; ?>
            </fieldset>
        <?php endif;

        if (!empty($scripts)) {
            $this->js("jQuery(document).ready(function($){\n" . implode("\n", $scripts) . "\n});");
        }
        ?>

        <?php if ($this->registrationOptIn != Field::STATE_HIDDEN) { ?>
            <?php
            $message = (!empty($this->xregistration->invalid['sendEmail']))
                ? '<span class="error" role="alert">' . $this->xregistration->invalid['sendEmail'] . '</span>'
                : '';
            $fieldclass = ($message) ? ' class="fieldWithErrors"' : '';

            //define mail preference options
            /*$options = array(
                '-1' => Lang::txt('COM_MEMBERS_REGISTER_RECEIVE_EMAIL_UPDATES_SELECT'),
                '1'  => Lang::txt('COM_MEMBERS_REGISTER_RECEIVE_EMAIL_UPDATES_YES'),
                '0'  => Lang::txt('COM_MEMBERS_REGISTER_RECEIVE_EMAIL_UPDATES_NO')
            );*/

            //if we dont have a mail pref option set to unanswered
            if (!isset($this->registration['sendEmail']) || $this->registration['sendEmail'] == '') {
                $registration = $this->registration;
                $registration['sendEmail'] = '-1';
                $this->set('registration', $registration);
            }

            ?>
            <fieldset>
                <legend><?php echo Lang::txt('COM_MEMBERS_REGISTER_LEGEND_EMAIL_UPDATES'); ?></legend>

                <div class="form-group">
                    <label for="sendEmail"<?php echo $fieldclass; ?>>
                        <?php
                        $checkedAttr = (
                            $this->registration['sendEmail'] == '1' || $this->registration['sendEmail'] == '-1'
                        )
                            ? 'checked="checked"'
                            : '';
                        ?>
                        <input class="option form-check-input" type="checkbox" name="sendEmail" id="sendEmail"
                            value="1" <?= $checkedAttr ?> />
                        <?php
                        $formRequiredText = ($this->registrationOptIn == Field::STATE_REQUIRED)
                            ? '<span class="required">' . Lang::txt('COM_MEMBERS_REGISTER_FORM_REQUIRED') . '</span>'
                            : '';
                        ?>
                        <?= Lang::txt('COM_MEMBERS_REGISTER_RECEIVE_EMAIL_UPDATES') ?> <?= $formRequiredText ?>
                    </label>
                    <?php echo $message; ?>
                </div>
            </fieldset><div class="clear"></div>
        <?php } ?>

        <?php if ($this->registrationCAPTCHA != Field::STATE_HIDDEN) { ?>
            <?php
            $captchas = Event::trigger('captcha.onDisplay');

            if (count($captchas) > 0) { ?>
                <fieldset<?= !empty($this->xregistration->invalid['captcha']) ? ' class="fieldWithErrors"' : '' ?>>
                    <legend><?php echo Lang::txt('COM_MEMBERS_REGISTER_HUMAN_CHECK'); ?></legend>
                    <?= (
                        isset($this->xregistration->invalid['captcha'])
                        && !empty($this->xregistration->invalid['captcha'])
                    )
                        ? '<span class="error" role="alert">' . $this->xregistration->invalid['captcha'] . '</span>'
                        : '' ?>
            <?php } ?>

            <label id="botcheck-label" for="botcheck">
                <?php
                $formRequiredText = $this->registrationCAPTCHA == Field::STATE_REQUIRED
                    ? '<span class="required">' . Lang::txt('COM_MEMBERS_REGISTER_FORM_REQUIRED') . '</span>'
                    : '';
                ?>
                <?= Lang::txt('COM_MEMBERS_REGISTER_BOT_CHECK_LABEL') ?> <?= $formRequiredText ?>
                <input type="text" class="form-control" name="botcheck" id="botcheck" value="" />
            </label>

            <?php if (count($captchas) > 0) {
                    echo implode("\n", $captchas); ?>
                </fieldset>
            <?php } ?>
        <?php } ?>

        <?php if ($this->registrationTOU != Field::STATE_HIDDEN) { ?>
            <fieldset>
                <legend><?php echo Lang::txt('COM_MEMBERS_REGISTER_TERMS_AND_CONDITIONS'); ?></legend>

                <div class="form-group">
                    <?php
                    $classAttr = (!empty($this->xregistration->invalid['usageAgreement']))
                        ? ' class="fieldWithErrors"'
                        : '';
                    ?>
                    <label for="usageAgreement"<?= $classAttr ?>>
                        <?php
                        $checkedAttr = $this->registration['usageAgreement'] ? ' checked="checked"' : '';
                        ?>
                        <input type="checkbox" class="option form-check-input" id="usageAgreement" value="1"
                            name="usageAgreement"<?= $checkedAttr ?>/>
                        <?php echo Lang::txt('COM_MEMBERS_REGISTER_TOS', Request::base(true)); ?>
                        <?= ($this->registrationTOU == Field::STATE_REQUIRED)
                            ? '<span class="required">' . Lang::txt('COM_MEMBERS_REGISTER_FORM_REQUIRED') . '</span>'
                            : '' ?>
                    </label>

                    <?= (!empty($this->xregistration->invalid['usageAgreement']))
                        ? '<span class="error" role="alert">' . $this->xregistration->invalid['usageAgreement']
                            . '</span>'
                        : '' ?>
                </div>
            </fieldset>
            <div class="clear"></div>
        <?php } elseif ($this->registration['usageAgreement']) { ?>
            <input name="usageAgreement" type="hidden" id="usageAgreement" value="checked" />
            <div class="clear"></div>
        <?php } ?>

        <p class="submit">
            <input type="submit" class="btn btn-success" name="<?= $this->task ?>"
                value="<?= Lang::txt('COM_MEMBERS_REGISTER_BUTTON_' . strtoupper((string) $this->task)) ?>" />
        </p>

        <input type="hidden" name="option" value="<?php echo $this->option; ?>" />
        <input type="hidden" name="controller" value="<?php echo $this->controller; ?>" />
        <input type="hidden" name="task" value="<?php echo $this->task; ?>" />
        <input type="hidden" name="act" value="submit" />
        <?php echo Html::input('token'); ?>
        <input type="hidden" name="base_uri" id="base_uri" value="<?php echo rtrim(Request::base(true), '/'); ?>" />
        <?php
        // urlencode is XSS protection added to this field, see ticket 1411
        ?>
        <input type="hidden" name="return" value="<?= urlencode($form_redirect) ?>" />
    </form>
</section><!-- / .main section -->
