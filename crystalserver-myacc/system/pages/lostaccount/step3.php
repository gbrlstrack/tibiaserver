<?php
global $action, $config, $twig, $template_path, $config_salt_enabled;

if ($action == 'step3') {
    if (!is_string($_REQUEST['passor'] ?? null) || !is_string($_REQUEST['passor2'] ?? null)
        || $_REQUEST['passor'] === '' || $_REQUEST['passor'] !== $_REQUEST['passor2']) {
        if ($eclipseRecovery) $recoveryNotice('As senhas precisam ser preenchidas e iguais.');
        else echo 'Please enter matching passwords.';
        return;
    }
    $recoveryError = null;
    $rec_key = trim($_REQUEST['key']);
    $nick = stripslashes($_REQUEST['nick']);
    $new_pass = trim($_REQUEST['passor']);
    $new_email = trim($_REQUEST['email']);
    if (Validator::characterName($nick)) {
        $player = new OTS_Player();
        $account = new OTS_Account();
        $player->find($nick);
        if ($player->isLoaded())
            $account = $player->getAccount();
        if ($account->isLoaded()) {
            $account_key = $account->getCustomField('key');
            if (!empty($account_key)) {
                if ($account_key == $rec_key) {
                    if (Validator::password($new_pass)) {
                        if (Validator::email($new_email)) {
                            $account->setEMail($new_email);
                            // getAccount() loads by ID without the name field.
                            if (USE_ACCOUNT_NAME) $account->setName($account->getCustomField('name'));

                            $tmp_new_pass = $new_pass;
                            if ($config_salt_enabled) {
                                $salt = generateRandomString(10, false, true, true);
                                $tmp_new_pass = $salt . $new_pass;
                            }

                            $account->setPassword(encrypt($tmp_new_pass));
                            $account->save();

                            if ($config_salt_enabled)
                                $account->setCustomField('salt', $salt);

                            $eclipse = $eclipseRecovery;
                            if (!$eclipse) {
                                echo 'Your account name, new password and new e-mail.<BR>
							<FORM ACTION="?subtopic=accountmanagement" onsubmit="return validate_form(this)" METHOD=post>
							<INPUT TYPE=hidden NAME="character" VALUE="">
							<TABLE CELLSPACING=1 CELLPADDING=4 BORDER=0 WIDTH=100%>
							<TR><TD BGCOLOR="' . $config['vdarkborder'] . '" class="white"><B>Your account name, new password and new e-mail</B></TD></TR>
							<TR><TD BGCOLOR="' . $config['darkborder'] . '">
							Account name:&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<b>' . $account->getCustomField('name') . '</b><BR>
							New password:&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<b>' . $new_pass . '</b><BR>
							New e-mail address:&nbsp;<b>' . $new_email . '</b><BR>';
                            }
                            $mailSent = false;
                            if ($account->getCustomField('email_next') < time()) {
                                $mailBody = '
								<h3>Your account name and new password!</h3>
								<p>Changed password and e-mail to your account in Lost Account Interface on server <a href="' . BASE_URL . '"><b>' . $config['lua']['serverName'] . '</b></a></p>
								<p>Account name: <b>' . $account->getCustomField('name') . '</b></p>
								<p>New password: <b>' . $new_pass . '</b></p>
								<p>E-mail: <b>' . $new_email . '</b> (this e-mail)</p>
								<br />
								<p><u>It\'s automatic e-mail from OTS Lost Account System. Do not reply!</u></p>';

                                $mailSent = _mail($account->getCustomField('email'), $config['lua']['serverName'] . " - New password to your account", $mailBody);
                                if (!$eclipse && $mailSent) {
                                    echo '<br /><small>Sent e-mail with your account name and password to new e-mail. You should receive this e-mail in 15 minutes. You can login now with new password!</small>';
                                } elseif (!$eclipse) {
                                    echo '<br /><p class="error">An error occurred while sending email! You will not receive e-mail with this informations. For Admin: More info can be found in system/logs/mailer-error.log</p>';
                                }
                            } elseif (!$eclipse) {
                                echo '<br /><small>You will not receive e-mail with this informations.</small>';
                            }
                            if ($eclipse) {
                                $twig->display('eclipse/pages/account/recovery-step.html.twig', [
                                    'heading' => 'Conta recuperada', 'stage' => 'complete-key',
                                    'message' => $mailSent ? 'Email e senha atualizados. Confira também o email da conta.' : 'Email e senha atualizados.',
                                    'kind' => 'success', 'account_login' => config('account_login_by_email') ? $new_email : (USE_ACCOUNT_NAME ? $account->getName() : $account->getNumber()), 'password_login' => $new_pass,
                                ]);
                                return;
                            }
                            echo '<INPUT TYPE=hidden NAME="account_login" VALUE="' . $account->getId() . '">
							<INPUT TYPE=hidden NAME="password_login" VALUE="' . $new_pass . '">
							</TD></TR></TABLE><BR>
							<TABLE CELLSPACING=0 CELLPADDING=0 BORDER=0 WIDTH=100%><TR><TD><div style="text-align:center">
							<INPUT TYPE=image NAME="Login" ALT="Login" SRC="' . $template_path . '/images/global/buttons/sbutton_login.gif" BORDER=0 WIDTH=120 HEIGHT=18></div>
							</TD></TR></FORM></TABLE></TABLE>';
                        } else
                            $recoveryError = Validator::getLastError();
                    } else
                        $recoveryError = Validator::getLastError();
                } else
                    $recoveryError = 'Wrong recovery key!';
            } else
                $recoveryError = 'Account of this character has no recovery key!';
        } else
            $recoveryError = 'Player or account of player <b>' . $nick . '</b> doesn\'t exist.';
    } else
        $recoveryError = 'Invalid player name format. If you have other characters on account try with other name.';
    if ($recoveryError !== null) {
        if ($eclipseRecovery) {
            $recoveryNotice(strip_tags($recoveryError), 'error', '?subtopic=lostaccount&action=step1&action_type=reckey&nick=' . urlencode($nick));
            return;
        }
        echo $recoveryError;
    }
    echo '<BR /><TABLE CELLSPACING=0 CELLPADDING=0 BORDER=0 WIDTH=100%><TR><TD><div style="text-align:center">
				<a href="?subtopic=lostaccount&action=step1&action_type=reckey&nick=' . urlencode($nick) . '" border="0"><IMG SRC="' . $template_path . '/images/global/buttons/sbutton_back.gif" NAME="Back" ALT="Back" BORDER=0 WIDTH=120 HEIGHT=18></a></div>
				</TD></TR></FORM></TABLE></TABLE>';
}
