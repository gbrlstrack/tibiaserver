<?php

$twig = require __DIR__ . '/../fixture/eclipse/bootstrap.php';
define('MYAAC', true);
define('BASE_URL', '/');
define('TABLE_PREFIX', 'myaac_');

function admin(): bool
{
    return $GLOBALS['adminMode'];
}

class ContentStatement implements IteratorAggregate
{
    private $rows;

    public function __construct(array $rows)
    {
        $this->rows = $rows;
    }

    public function fetch()
    {
        return $this->rows[0] ?? false;
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->rows);
    }
}

class ContentAccount
{
    public $level = 30;
    public $vote = 0;

    public function getId(): int
    {
        return 17;
    }

    public function getCustomField(string $name): int
    {
        return $this->vote;
    }

    public function getLevel(): int
    {
        return $this->level;
    }

    public function getPlayers(): array
    {
        return [$this];
    }

    public function getPlayersList(): array
    {
        return [$this];
    }
}

$scenario = $argv[1] ?? 'poll-eligible';
$template_name = 'tibiacom';
$template_path = 'templates/tibiacom';
$config = ['eclipse_enabled' => true, 'darkborder' => '#222', 'lightborder' => '#333', 'vdarkborder' => '#111'];
$adminMode = strpos($scenario, '-admin') !== false;
$logged = strpos($scenario, '-visitor') === false;
$account_logged = new ContentAccount();
if ($scenario === 'poll-blocked') {
    $account_logged->level = 10;
}
if ($scenario === 'poll-voted') {
    $account_logged->vote = 2;
}

$poll = [
    'id' => 2, 'question' => 'Qual evento?', 'description' => 'Escolha uma opção',
    'start' => time() - 3600, 'end' => time() + ($scenario === 'poll-closed' ? -1 : 3600),
    'votes_all' => 3,
];
$answers = [
    ['answer_id' => 1, 'answer' => 'Corrida', 'votes' => 2],
    ['answer_id' => 2, 'answer' => 'Arena', 'votes' => 1],
];
$report = [
    'id' => 3, 'account' => 17, 'type' => 1, 'tag' => 1,
    'subject' => 'Parede com falha', 'text' => "Primeira linha\nSegunda linha",
    'status' => 1,
];

$db = new class($poll, $answers, $report) {
    private $poll;
    private $answers;
    private $report;

    public function __construct(array $poll, array $answers, array $report)
    {
        $this->poll = $poll;
        $this->answers = $answers;
        $this->report = $report;
    }

    public function tableName(string $name): string
    {
        return $name;
    }

    public function query(string $sql): ContentStatement
    {
        if (strpos($sql, 'SELECT') !== 0) {
            throw new RuntimeException('Fixture attempted a write');
        }
        if (strpos($sql, 'MAX(end)') !== false || strpos($sql, 'MAX(id)') !== false) {
            return new ContentStatement([[0]]);
        }
        if (strpos($sql, 'myaac_polls_answers') !== false) {
            return new ContentStatement($this->answers);
        }
        if (strpos($sql, 'myaac_polls') !== false) {
            return new ContentStatement(strpos($sql, '`end` <') !== false ? [] : [$this->poll]);
        }
        if (strpos($sql, 'myaac_bugtracker') !== false) {
            return new ContentStatement(strpos($sql, '`type` = 2') !== false
                ? [['reply' => 1, 'who' => 1, 'text' => 'Investigando']]
                : [$this->report]);
        }
        throw new RuntimeException('Unexpected fixture query: ' . $sql);
    }
};

$cases = [
    'poll-visitor' => [[], ['Qual evento?', 'Entre na sua conta'], ['name="answer"']],
    'poll-eligible' => [['id' => '2'], ['name="answer" value="1"', 'name="continue" value="Submit"'], ['66.67%']],
    'poll-voted' => [['id' => '2'], ['Você já votou', '66.67%'], ['name="answer"']],
    'poll-blocked' => [['id' => '2'], ['nível 20'], ['name="answer"', '66.67%']],
    'poll-closed' => [['id' => '2'], ['Resultado da enquete', '66.67%'], ['name="answer"']],
    'poll-admin' => [['control' => 'true'], ['name="answers"', 'name="submit"'], ['name="continue"']],
    'bug-visitor' => [[], ['Entre na sua conta', 'redirect='], ['name="text"']],
    'bug-list' => [[], ['Parede com falha', 'Novo relato'], ['control=true']],
    'bug-detail' => [['id' => '3'], ['Parede com falha', 'Investigando', 'reply=true'], ['control=true']],
    'bug-add' => [['add' => 'true'], ['name="subject"', 'name="tags"', 'name="submit"'], ['name="finish"']],
    'bug-admin' => [['control' => 'true'], ['Parede com falha', 'acc=17'], ['Novo relato']],
];

[$_REQUEST, $expected, $unexpected] = $cases[$scenario];
$_POST = [];
$page = strpos($scenario, 'poll-') === 0 ? 'polls' : 'bugtracker';
ob_start();
require $eclipseSiteRoot . '/system/pages/' . $page . '.php';
$html = ob_get_clean();
foreach ($expected as $marker) {
    if (strpos($html, $marker) === false) {
        throw new RuntimeException($scenario . ': missing ' . $marker);
    }
}
foreach ($unexpected as $marker) {
    if (strpos($html, $marker) !== false) {
        throw new RuntimeException($scenario . ': unexpected ' . $marker);
    }
}
echo $scenario . " controller passed\n";
