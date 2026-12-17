<?php
// No real mail or shop database. Reuse the actual catalog model and its
// SQL on a small SQLite fixture, emulating only MySQL date/lock functions.
namespace Opencart\System\Library {
	class Language {
		private string $path;
		private array $strings;
		public function __construct(private string $language) {}
		public function addPath(string $path): void { $this->path = $path; }
		public function load(string $file): void {
			$_ = [];
			require $this->path . $this->language . '/' . $file . '.php';
			$this->strings = $_;
		}
		public function get(string $key): string { return $this->strings[$key]; }
	}

	class Mail {
		public static array $messages = [];
		public static bool $accept = true;
		public static ?\Closure $onSend = null;
		private string $text;
		public function __construct(string $engine, array $options) {}
		public function setTo(string $email): void {}
		public function setFrom(string $email): void {}
		public function setSender(string $name): void {}
		public function setSubject(string $subject): void {}
		public function setText(string $text): void { $this->text = $text; }
		public function send(): bool {
			if (!self::$accept) return false;
			self::$messages[] = $this->text;
			if (self::$onSend) (self::$onSend)();
			return true;
		}
	}
}

namespace Opencart\System\Engine {
	class Model {
		public array $settings = [
			'config_store_id' => 0, 'config_theme' => 'ai_simple', 'theme_ai_simple_status' => 1,
			'theme_ai_simple_restock_status' => 1, 'config_language' => 'ru-ru',
			'config_email' => 'test@example.invalid', 'config_name' => 'Test', 'config_mail_engine' => 'fixture'
		];
		public array $data = [];
		public array $server = ['REMOTE_ADDR' => '192.0.2.1'];
		public \PDO $pdo;
		private int $affected = 0;
		public function __construct() {
			$this->pdo = new \PDO('sqlite::memory:');
			$this->pdo->exec(<<<'SQL'
				CREATE TABLE oc_ocn_restock(restock_id INTEGER PRIMARY KEY, store_id INTEGER,product_id INTEGER,language TEXT,
					email TEXT COLLATE NOCASE,options TEXT,request_key TEXT UNIQUE,token_hash TEXT UNIQUE,ip_hash TEXT,
					status TEXT,date_added TEXT,date_modified TEXT);
				CREATE TABLE oc_product(product_id INTEGER PRIMARY KEY,master_id INTEGER,quantity INTEGER,minimum INTEGER,
					variant TEXT,override TEXT,status INTEGER,date_available TEXT);
				CREATE TABLE oc_product_to_store(product_id INTEGER,store_id INTEGER);
				CREATE TABLE oc_product_description(product_id INTEGER, language_id INTEGER, name TEXT);
				CREATE TABLE oc_language(language_id INTEGER,code TEXT,status INTEGER);
				CREATE TABLE oc_product_option(product_option_id INTEGER, option_id INTEGER,product_id INTEGER, required INTEGER);
				CREATE TABLE oc_option(option_id INTEGER,type TEXT,sort_order INTEGER);
				CREATE TABLE oc_option_description(option_id INTEGER,language_id INTEGER,name TEXT);
				CREATE TABLE oc_product_option_value(product_option_id INTEGER,product_id INTEGER,product_option_value_id INTEGER,option_value_id INTEGER,subtract INTEGER,quantity INTEGER);
				CREATE TABLE oc_option_value(option_value_id INTEGER,option_id INTEGER,sort_order INTEGER);
				CREATE TABLE oc_option_value_description(option_value_id INTEGER,language_id INTEGER,name TEXT);
				INSERT INTO oc_product VALUES
					(1,0,6,2,'','',1,'2020-01-01'), (2,1,6,2,'{"8":"81"}','{"variant":{"8":1}}',1,'2020-01-01'),
					(3,0,0,1,'','',1,'2020-01-01'),(4,0,0,1,'','',0,'2020-01-01'),(5,0,0,1,'','',1,'2099-01-01');
				INSERT INTO oc_product_to_store SELECT product_id, 0 FROM oc_product;
				INSERT INTO oc_language VALUES (1,'en-gb',1),(2,'ru-ru',1);
				INSERT INTO oc_product_description SELECT product_id, 2, 'Товар' FROM oc_product;
				INSERT INTO oc_product_description VALUES (3,1,'Product');
				INSERT INTO oc_product_option VALUES (8,8,1,1),(9,9,1,0);
				INSERT INTO oc_option VALUES (8,'select',1),(9,'checkbox',2);
				INSERT INTO oc_option_description VALUES (8,2,'Размер'),(9,2,'Цвет');
				INSERT INTO oc_product_option_value VALUES (8,1,81,21,1,1),(8,1,82,22,1,2),(9,1,91,31,1,2),(9,1,92,32,0,0);
				INSERT INTO oc_option_value VALUES (21,8,1),(22,8,2),(31,9,1),(32,9,2);
				INSERT INTO oc_option_value_description VALUES (21,2,'M'),(22,2,'L'),(31,2,'Синий'),(32,2,'Красный');
			SQL);
		}
		public function __get(string $key): self { return $this; }
		public function get(string $key): mixed { return $this->settings[$key] ?? ''; }
		public function link(string $route, array $params, bool $js = false): string {
			return 'https://example.invalid/?route=' . $route . '&' . http_build_query($params);
		}
		public function escape(string $value): string { return str_replace("'", "''", $value); }
		public function query(string $sql): object {
			if (str_contains($sql, 'GET_LOCK(')) return (object)['row' => ['acquired' => 1]];
			if (str_contains($sql, 'RELEASE_LOCK(')) return (object)[];
			$sql = preg_replace('/DATE_SUB\(NOW\(\), INTERVAL (\d+) (DAY|HOUR)\)/', "datetime('now','-$1 $2')", $sql);
			$statement = $this->pdo->query(str_replace('NOW()', "datetime('now')", $sql));
			$this->affected = $statement->rowCount();
			$rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
			return (object)['rows' => $rows,'row' => $rows[0] ?? [],'num_rows' => count($rows)];
		}
		public function countAffected(): int { return $this->affected; }
		public function write(string $message): void { throw new \RuntimeException($message); }
	}
}

namespace {
	use Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog\Restock;
	use Opencart\System\Library\Mail;
	define('DB_PREFIX', 'oc_');
	define('DB_DATABASE', 'memory');
	function oc_validate_email(string $email): bool { return strlen($email) <= 96 && filter_var($email, FILTER_VALIDATE_EMAIL); }
	function checkRestock(bool $ok, string $case): void { if (!$ok) throw new RuntimeException($case); }
	function mailToken(): string {
		preg_match('/[?&]token=([a-f0-9]{64})/', end(Mail::$messages), $match);
		return $match[1] ?? '';
	}
	require dirname(__DIR__) . '/ocn_theme_ai_simple.ocmod/catalog/model/catalog/restock.php';
	$model = new Restock();
	$form = $model->getForm(1);
	checkRestock(!$form['sold_out'] && $form['options'][0]['product_option_value'][0]['disabled'], 'Option below minimum');
	$fixed = $model->getForm(2);
	checkRestock($fixed['sold_out'] && count($fixed['options']) === 1, 'Fixed unavailable variant');
	checkRestock(!$model->getForm(4) && !$model->getForm(5), 'Disabled and future products');
	$post = ['product_id' => 1, 'restock_token' => $form['token'], 'email' => 'alert@example.invalid',
		'agree' => '1', 'option' => [8 => '81', 9 => ['92', '91']]];
	checkRestock(isset($model->subscribe(['restock_token' => 'wrong'] + $post)['warning']), 'Session check');
	$errors = $model->subscribe(['email' => 'bad', 'agree' => '0', 'option' => []] + $post);
	checkRestock(isset($errors['email'], $errors['agree'], $errors['option']), 'Agreement and required fields');
	foreach ([[8 => 83], [8 => 81,9 => [91,91]], [8 => [81]], [8 => 81, 99 => 1], [8 => 82]] as $bad) {
		checkRestock(isset($model->subscribe(['option' => $bad] + $post)['option']), 'Invalid or available choice');
	}
	checkRestock(!$model->subscribe($post) && count(Mail::$messages) === 1, 'One confirmation');
	$token = mailToken();
	$record = $model->query('SELECT * FROM oc_ocn_restock')->row;
	checkRestock($token && $record['token_hash'] === hash('sha256', $token) && !str_contains(json_encode($record), $token), 'No plain token');
	$post['option'] = [9 => [91,92], 8 => 81];
	checkRestock(!$model->subscribe($post) && count(Mail::$messages) === 1, 'Deduplicate selections independent of order');
	$model->settings['config_store_id'] = 1;
	checkRestock(!$model->getForm(1) && !$model->manage($token,true), 'Wrong store');
	$model->settings['config_store_id'] = 0;
	checkRestock(!$model->manage('invalid',true) && $model->manage($token,true) && !$model->manage($token,true), 'Confirm once');
	checkRestock(!$model->process(), 'Selected value is still out of stock');
	$model->pdo->exec('UPDATE oc_product_option_value SET quantity=2 WHERE product_option_value_id=81');
	$model->pdo->exec('UPDATE oc_product_option_value SET quantity=0 WHERE product_option_value_id=91');
	checkRestock(!$model->process(), 'Check every selected checkbox');
	$model->pdo->exec('UPDATE oc_product_option_value SET quantity=2 WHERE product_option_value_id=91');
	$model->pdo->exec('UPDATE oc_product SET status=0 WHERE product_id=1');
	checkRestock(!$model->process(), 'Unpublished product');
	$model->pdo->exec('UPDATE oc_product SET status=1 WHERE product_id=1');
	$model->settings['config_language'] = 'en-gb';
	Mail::$accept = false;
	checkRestock(!$model->process(), 'Transport refused message');
	Mail::$accept = true;
	$other = -1;
	Mail::$onSend = static function () use ($model, &$other): void {
		Mail::$onSend = null;
		$other = $model->process();
	};
	checkRestock($model->process() === 1 && $other === 0 && !$model->process() && count(Mail::$messages) === 2, 'Exclusive claim');
	checkRestock(str_contains(end(Mail::$messages), 'Размер: M') && str_contains(end(Mail::$messages), 'language=ru-ru'), 'Original locale');
	checkRestock(!$model->query('SELECT * FROM oc_ocn_restock')->rows, 'Delete notified rows');

	$post = ['product_id' => 3, 'restock_token' => $model->getForm(3)['token'], 'email' => 'test@example.invalid','agree' => '1'];
	checkRestock(!$model->subscribe($post) && str_contains(end(Mail::$messages), 'Confirm within'), 'English confirmation');
	$old = mailToken();
	$model->pdo->exec("UPDATE oc_ocn_restock SET date_added=datetime('now','-49 hours')");
	checkRestock(!$model->manage($old,true) && !$model->subscribe($post) && mailToken() !== $old, 'Expired token and new request');
	checkRestock($model->manage(mailToken(),true) && $model->manage(mailToken(),false) && !$model->manage(mailToken(),false), 'Unsubscribe once');
	checkRestock(!$model->query('SELECT * FROM oc_ocn_restock')->rows, 'Delete cancelled rows');
	$count = count(Mail::$messages);
	for ($i=0; $i<17; $i++) $model->subscribe(['email' => 'test' . $i . '@example.invalid'] + $post);
	checkRestock(count(Mail::$messages) === $count + 15, 'IP quota');
	echo "Restock checks passed\n";
}
