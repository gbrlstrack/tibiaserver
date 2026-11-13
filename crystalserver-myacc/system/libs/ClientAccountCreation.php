<?php
defined('MYAAC') or die('Direct access not allowed!');

function clientAccountCreationResponse($request): array
{
    global $config, $db;
    try {
        if (!$request instanceof stdClass || (isset($request->type) && isset($request->Type))) {
            throw new InvalidArgumentException('Invalid request format.');
        }
        $action = strtolower(clientCreationField($request, isset($request->type) ? 'type' : 'Type'));
        if (empty($config['client_account_creation_enabled'])) {
            throw new InvalidArgumentException('Account creation is disabled on this server.');
        }
        switch ($action) {
            case 'getaccountcreationstatus':
                return ['Worlds' => [getServerStatus()], 'RecommendedWorld' => configLua('serverName'), 'IsCaptchaDeactivated' => true];
            case 'generatecharactername':
                require_once LIBS . 'CreateCharacter.php';
                $creator = new CreateCharacter();
                for ($i = 0; $i < 20; ++$i) {
                    $name = 'Adventurer ' . chr(random_int(65, 90)) . chr(random_int(97, 122)) . chr(random_int(97, 122)) . chr(random_int(97, 122));
                    $errors = [];
                    if ($creator->checkName($name, $errors)) return ['GeneratedName' => $name];
                }
                throw new InvalidArgumentException('Unable to suggest a character name. Please try again.');
            case 'checkcharactername':
                require_once LIBS . 'CreateCharacter.php';
                $name = clientCreationField($request, 'CharacterName');
                $errors = [];
                return ['CharacterName' => $name, 'IsAvailable' => (new CreateCharacter())->checkName($name, $errors)];
            case 'checkemail':
                $email = strtolower(clientCreationField($request, isset($request->Email) ? 'Email' : 'EMail'));
                $valid = Validator::email($email) && !$db->query('SELECT id FROM accounts WHERE email = ' . $db->quote($email))->fetch();
                return $valid ? ['IsValid' => true, 'EMail' => $email] : ['IsValid' => false, 'errorCode' => 59, 'errorMessage' => 'Email is invalid or already registered.', 'EMail' => $email];
            case 'checkpassword':
                $password = clientCreationField($request, 'Password1');
                $errors = validatePassword($password);
                return [
                    'PasswordRequirements' => ['PasswordLength' => !in_array(0, $errors), 'InvalidCharacters' => !in_array(1, $errors), 'HasLowerCase' => !in_array(2, $errors), 'HasUpperCase' => !in_array(3, $errors), 'HasNumber' => !in_array(4, $errors)],
                    'Password1' => $password, 'PasswordStrength' => !$errors ? 4 : max(0, 4 - count($errors)),
                    'PasswordStrengthColor' => !$errors ? '#20a000' : '#ec644b', 'PasswordValid' => !$errors,
                ];
            case 'createaccountandcharacter':
                $email = strtolower(clientCreationField($request, 'EMail'));
                $password = clientCreationField($request, 'Password');
                $name = ucwords(strtolower(clientCreationField($request, 'CharacterName')));
                $sex = strtolower(clientCreationField($request, 'CharacterSex'));
                if (!Validator::email($email)) throw new InvalidArgumentException('Invalid email format.');
                if (validatePassword($password)) throw new InvalidArgumentException('Password does not meet the requirements.');
                if (!in_array($sex, ['male', 'female'], true)) throw new InvalidArgumentException('Invalid character sex.');
                if ($db->query('SELECT id FROM accounts WHERE email = ' . $db->quote($email))->fetch()) throw new InvalidArgumentException('Email already exists.');
                require_once LIBS . 'CreateCharacter.php';
                $errors = [];
                $vocation = isset($request->Vocation) ? filter_var($request->Vocation, FILTER_VALIDATE_INT) : null;
                $town = isset($request->Town) ? filter_var($request->Town, FILTER_VALIDATE_INT) : null;
                if (count($config['character_towns']) === 1) $town = $config['character_towns'][0];
                if (!(new CreateCharacter())->check($name, $sex === 'male' ? 1 : 0, $vocation, $town, $errors)) {
                    throw new InvalidArgumentException(strip_tags(implode(' ', $errors)));
                }
                $account = createAccount(['email' => $email, 'password' => $password, 'characterName' => $name, 'characterSex' => $sex === 'male' ? 1 : 0, 'vocation' => $vocation, 'town' => $town]);
                return ['Success' => true, 'AccountID' => $account];
            default:
                throw new InvalidArgumentException('Unknown action.');
        }
    } catch (InvalidArgumentException $error) {
        return ['errorCode' => 101, 'errorMessage' => $error->getMessage(), 'Success' => false, 'IsRecaptcha2Requested' => false];
    }
}

function clientCreationField(stdClass $request, string $name): string
{
    if (!isset($request->$name) || !is_string($request->$name) || $request->$name === '') {
        throw new InvalidArgumentException('Missing or invalid field: ' . $name);
    }
    return $request->$name;
}

/**
 * Function to return server status as array to worlds list
 *
 * @return array
 */
function getServerStatus(): array
{
  global $db;
  $playersOnline = $db->query("SELECT COUNT(*) FROM `players_online`")->fetchAll()[0][0] ?? 0;
  $date          = $db->query("SELECT `date` FROM `myaac_changelog`")->fetch()['date'] ?? 0;
  switch (configLua('worldType')) {
    default:
    case 'pvp':
      $pvpType = "Open PVP";
      break;
    case 'no-pvp':
      $pvpType = 'Optional PVP';
      break;
    case 'pvp-enforced':
      $pvpType = 'PVP';
      break;
    case 'retro-pvp':
      $pvpType = 'Retro PvP';
      break;
  }
  return [
    "Name"                        => configLua('serverName'),
    "PlayersOnline"               => intval($playersOnline),
    "CreationDate"                => intval($date),
    "Region"                      => "America",
    "PvPType"                     => $pvpType,
    "PremiumOnly"                 => configLua('onlyPremiumAccount'),
    "TransferType"                => "Blocked",
    "BattlEyeActivationTimestamp" => intval($date),
    "BattlEyeInitiallyActive"     => 0
  ];

}

/**
 * Function to check strength of password
 *
 * @param $password
 * @return array|int[]
 */
function validatePassword($password): array
{
  $checks    = [];
  $minLength = 10;
  $invalids  = [' ', '\'', '"', '\\', '/'];

  if (strlen($password) < $minLength || strlen($password) > 29) $checks = [0];
  foreach ($invalids as $char) {
    if (strpos($password, $char) !== false) $checks = array_merge($checks, [1]);
  }
  if (!preg_match('/[a-z]/', $password)) $checks = array_merge($checks, [2]);
  if (!preg_match('/[A-Z]/', $password)) $checks = array_merge($checks, [3]);
  if (!preg_match('/[0-9]/', $password)) $checks = array_merge($checks, [4]);
  return $checks;
}

/**
 * Function to create account
 *
 * @param array $data
 * @return false|string
 * @throws Exception
 */
function createAccount(array $data)
{
  global $db, $config, $twig;
  // Account, character, equipment and action logs must succeed together.
  if ($db->inTransaction()) throw new RuntimeException('Unexpected active transaction.');
  $db->beginTransaction();
  $bufferLevel = ob_get_level();
  try {
    $account_name = USE_ACCOUNT_NAME ?
      'player' . bin2hex(random_bytes(8))
      : (string)random_int(1000000, 9999999);

    if (USE_ACCOUNT_NAME && mb_strtolower($account_name) == mb_strtolower($data['password'])) {
      throw new Exception('Password may not be the same as account name.');
    }

    $account_db = new OTS_Account();
    if (USE_ACCOUNT_NAME) $account_db->find($account_name);
    else $account_db->load($account_name);
    if ($account_db->isLoaded()) {
      throw new Exception('Account with this name already exist.');
    }

    $country = 'br';

    $new_account = new OTS_Account();
    if (USE_ACCOUNT_NAME) $new_account->create($account_name);
    else $new_account->create(null, (int)$account_name);

    $config_salt_enabled = $db->hasColumn('accounts', 'salt');
    if ($config_salt_enabled) {
      $salt             = generateRandomString(10, false, true, true);
      $data['password'] = $salt . $data['password'];
      $new_account->setCustomField('salt', $salt);
    }

    $new_account->setPassword(encrypt($data['password']));
    $new_account->setEMail($data['email']);
    $new_account->setCustomField('created', time());
    $new_account->setCustomField('country', $country);
    $new_account->save();

    $new_account->logAction('Account created.');

    if (($premdays = ($config['account_premium_days'] ?? 0)) > 0) {
      if ($db->hasColumn('accounts', 'premend')) { // othire
        $new_account->setCustomField('premend', time() + $premdays * 86400);
      } else {
        $new_account->setCustomField('premdays', $premdays);
        $lastDay = ($premdays < OTS_Account::GRATIS_PREMIUM_DAYS) ? time() + ($premdays * 86400) : 0;
        $new_account->setCustomField('lastday', $lastDay);
      }
    }

    if (($welcomeCoins = ($config['account_welcome_coins'] ?? 0)) > 0) {
      $coinType = $config['account_coin_type_usage'] ?? 'coins_transferable';
      $new_account->setCustomField($coinType, $welcomeCoins);
    }

    // CreateCharacter renders success HTML; keep the JSON response clean.
    ob_start();
    require_once LIBS . 'CreateCharacter.php';
    $errors = [];
    if (!(new CreateCharacter())->doCreate($data['characterName'], $data['characterSex'], $data['vocation'], $data['town'], $new_account, $errors)) {
      throw new InvalidArgumentException(strip_tags(implode(' ', $errors)) ?: 'Unable to create character.');
    }
    ob_end_clean();

    if ($config['mail_enabled'] && $config['account_mail_verify']) {
      $hash = md5(generateRandomString(16, true, true) . $data['email']);
      $new_account->setCustomField('email_hash', $hash);

      $verify_url = getLink('account/confirm_email/' . $hash);
      $body_html  = $twig->render('mail.account.verify.html.twig', array(
        'account'    => $account_name,
        'verify_url' => generateLink($verify_url, $verify_url, true)
      ));

      if (!_mail($data['email'], 'New account on ' . configLua('serverName'), $body_html)) {
        throw new Exception('An error occurred while sending email! Account not created. Try again. For Admin: More info can be found in system/logs/mailer-error.log');
      }
    } else if ($config['mail_enabled'] && $config['account_welcome_mail']) {
      $mailBody = $twig->render('account.welcome_mail.html.twig', ['account' => $account_name]);
      if (!_mail($data['email'], 'Your account on ' . configLua('serverName'), $mailBody)) {
        throw new Exception('An error occurred while sending email. For Admin: More info can be found in system/logs/mailer-error.log');
      }
    }

    $db->commit();
    return $account_name;
  } catch (Throwable $e) {
    while (ob_get_level() > $bufferLevel) ob_end_clean();
    if ($db->inTransaction()) $db->rollBack();
    throw $e;
  }
}
