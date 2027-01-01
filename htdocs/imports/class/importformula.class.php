<?php
/**
 * Restricted, source-only expressions for calculated import fields.
 */

require_once __DIR__.'/../../core/class/dolsafeeval.class.php';

/**
 * Validate and evaluate an import expression without executing PHP code.
 */
class ImportFormula
{
	/** @var string Normalized arithmetic expression */
	private $expression = '';

	/** @var array<string,int> Source variables and zero-based column positions */
	private $columns = array();

	/** @var string[]|null Literal search and replacement strings */
	private $replacement = null;

	/** @var array<int,array{literal?:string,column?:string}>|null Literal text and source references */
	private $template = null;

	/** @var int|null Optional final-result precision */
	private $precision;

	/**
	 * @param string $expression Import expression
	 * @param int|null $precision Decimal places, or null for no rounding
	 * @throws InvalidArgumentException Invalid expression or precision
	 */
	public function __construct($expression, $precision = null)
	{
		if ($precision !== null && (!is_int($precision) || $precision < 0 || $precision > 8)) {
			throw new InvalidArgumentException('ImportInvalidRounding');
		}
		$this->precision = $precision;
		$expression = trim($expression);
		if ($expression === '' || strlen($expression) > DolSafeEval::MAX_LENGTH || !preg_match('//u', $expression)) {
			throw new InvalidArgumentException('ImportInvalidFormula');
		}
		if (preg_match('/^REPLACE\s*\(/i', $expression)) {
			$this->parseReplacement($expression);
		} elseif (self::isTextTemplate($expression) || ($precision === null && preg_match('/^\[[A-Z]+\]$/i', $expression))) {
			$this->parseTemplate($expression);
		} else {
			$this->parseArithmetic($expression);
		}
	}

	/**
	 * Distinguish text templates from arithmetic without accepting executable syntax.
	 *
	 * @param string $expression Import expression
	 * @return bool True for literal text surrounding source references
	 */
	public static function isTextTemplate($expression)
	{
		$literals = preg_replace('/\[[A-Z]+\]/i', '', $expression);
		return preg_match('/\[[A-Z]+\]/i', $expression) && preg_match('/[\p{L}_]/u', $literals) && preg_match('/^[\p{L}\p{N}_ .,:\/-]*$/u', $literals);
	}

	/**
	 * @param string $expression Text template
	 * @return void
	 * @throws InvalidArgumentException Invalid precision or excessive complexity
	 */
	private function parseTemplate($expression)
	{
		if ($this->precision !== null) {
			throw new InvalidArgumentException('ImportInvalidRounding');
		}
		$parts = preg_split('/(\[[A-Z]+\])/i', $expression, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
		if (count($parts) > DolSafeEval::MAX_TOKENS) {
			throw new InvalidArgumentException('ImportInvalidFormula');
		}
		$this->template = array();
		foreach ($parts as $part) {
			if (preg_match('/^\[([A-Z]+)\]$/i', $part, $match)) {
				$this->template[] = array('column' => $this->addColumn($match[1]));
			} else {
				$this->template[] = array('literal' => $part);
			}
		}
	}

	/**
	 * @param string $letters Column letters
	 * @return string Variable name
	 * @throws InvalidArgumentException Column reference is too large
	 */
	private function addColumn($letters)
	{
		$letters = strtoupper($letters);
		$length = strlen($letters);
		if ($length > 4) {
			throw new InvalidArgumentException('ImportInvalidFormulaColumn');
		}
		$position = 0;
		for ($i = 0; $i < $length; $i++) {
			$position = $position * 26 + ord($letters[$i]) - ord('A') + 1;
		}
		$name = 'column'.$letters;
		$this->columns[$name] = $position - 1;
		return $name;
	}

	/**
	 * @param string $expression Arithmetic expression
	 * @return void
	 * @throws InvalidArgumentException Invalid grammar
	 */
	private function parseArithmetic($expression)
	{
		$offset = 0;
		$depth = 0;
		$tokens = 0;
		$nodes = 0;
		$unarydepth = 0;
		$operand = true;
		while ($offset < strlen($expression)) {
			if (preg_match('/\G\s+/', $expression, $match, 0, $offset)) {
				$offset += strlen($match[0]);
				continue;
			}
			if (++$tokens > DolSafeEval::MAX_TOKENS) {
				throw new InvalidArgumentException('ImportInvalidFormula');
			}
			if ($operand && preg_match('/\G\[([A-Z]+)\]/i', $expression, $match, 0, $offset)) {
				$this->expression .= '$'.$this->addColumn($match[1]).' ';
				$offset += strlen($match[0]);
				$operand = false;
				$unarydepth = 0;
				$nodes++;
			} elseif ($operand && preg_match('/\G(?:[0-9]+(?:[.,][0-9]*)?|[.,][0-9]+)/', $expression, $match, 0, $offset)) {
				$number = str_replace(',', '.', $match[0]);
				if ($number[0] === '.') {
					$number = '0'.$number;
				}
				if (substr($number, -1) === '.') {
					$number .= '0';
				}
				$this->expression .= $number.' ';
				$offset += strlen($match[0]);
				$operand = false;
				$unarydepth = 0;
				$nodes++;
			} else {
				$char = $expression[$offset++];
				if ($operand && ($char === '+' || $char === '-')) {
					$this->expression .= $char.' ';
					$nodes++;
					if (++$unarydepth + $depth > DolSafeEval::MAX_DEPTH) {
						throw new InvalidArgumentException('ImportInvalidFormula');
					}
				} elseif ($operand && $char === '(') {
					if (++$depth + $unarydepth > DolSafeEval::MAX_DEPTH) {
						throw new InvalidArgumentException('ImportInvalidFormula');
					}
					$this->expression .= '( ';
				} elseif (!$operand && $char === ')' && $depth > 0) {
					$depth--;
					$this->expression .= ') ';
				} elseif (!$operand && strpos('+-*/', $char) !== false) {
					$this->expression .= $char.' ';
					$operand = true;
					$nodes++;
				} else {
					throw new InvalidArgumentException('ImportInvalidFormula');
				}
			}
			if ($nodes > DolSafeEval::MAX_NODES || strlen($this->expression) > DolSafeEval::MAX_LENGTH) {
				throw new InvalidArgumentException('ImportInvalidFormula');
			}
		}
		if ($operand || $depth !== 0) {
			throw new InvalidArgumentException('ImportInvalidFormula');
		}
	}

	/**
	 * @param string $expression REPLACE expression
	 * @return void
	 * @throws InvalidArgumentException Invalid grammar or text rounding
	 */
	private function parseReplacement($expression)
	{
		if ($this->precision !== null) {
			throw new InvalidArgumentException('ImportInvalidRounding');
		}
		if (!preg_match('/^REPLACE\s*\(\s*\[([A-Z]+)\]\s*([;,])\s*/i', $expression, $match)) {
			throw new InvalidArgumentException('ImportInvalidFormula');
		}
		$this->addColumn($match[1]);
		$separator = $match[2];
		$offset = strlen($match[0]);
		$search = $this->readString($expression, $offset);
		if (!preg_match('/\G\s*'.preg_quote($separator, '/').'\s*/', $expression, $match, 0, $offset)) {
			throw new InvalidArgumentException('ImportInvalidFormula');
		}
		$offset += strlen($match[0]);
		$replacement = $this->readString($expression, $offset);
		if (!preg_match('/\G\s*\)\s*$/', $expression, $match, 0, $offset)) {
			throw new InvalidArgumentException('ImportInvalidFormula');
		}
		$this->replacement = array($search, $replacement);
	}

	/**
	 * @param string $expression Expression containing a quoted literal
	 * @param int $offset Current position, advanced after the closing quote
	 * @return string Unescaped literal
	 * @throws InvalidArgumentException Invalid string syntax
	 */
	private function readString($expression, &$offset)
	{
		if (!isset($expression[$offset]) || ($expression[$offset] !== '"' && $expression[$offset] !== "'")) {
			throw new InvalidArgumentException('ImportInvalidFormula');
		}
		$quote = $expression[$offset++];
		$value = '';
		while ($offset < strlen($expression)) {
			$char = $expression[$offset++];
			if ($char === $quote) {
				return $value;
			}
			if ($char === '\\') {
				if (!isset($expression[$offset]) || ($expression[$offset] !== $quote && $expression[$offset] !== '\\')) {
					throw new InvalidArgumentException('ImportInvalidFormula');
				}
				$char = $expression[$offset++];
			}
			$value .= $char;
		}
		throw new InvalidArgumentException('ImportInvalidFormula');
	}

	/**
	 * @param int $sourcecount Number of columns in the source file
	 * @return void
	 * @throws InvalidArgumentException Reference outside the source file
	 */
	public function validateColumns($sourcecount)
	{
		foreach ($this->columns as $position) {
			if ($position >= $sourcecount) {
				throw new InvalidArgumentException('ImportInvalidFormulaColumn');
			}
		}
	}

	/**
	 * @param array<int,array{val:mixed,type:int}> $record Original source record
	 * @param int $base Record index base, 0 for CSV and 1 for XLSX
	 * @return string Calculated value, with a decimal dot for numbers
	 * @throws InvalidArgumentException Missing or non-numeric source data
	 * @throws DolSafeEvalException Failed arithmetic evaluation
	 */
	public function evaluate($record, $base = 0)
	{
		$variables = array();
		foreach ($this->columns as $name => $position) {
			if (!isset($record[$position + $base]) || !array_key_exists('val', $record[$position + $base])) {
				throw new InvalidArgumentException('ImportInvalidFormulaColumn');
			}
			$value = $record[$position + $base]['val'];
			if ($value !== null && !is_scalar($value)) {
				throw new InvalidArgumentException('ImportInvalidFormulaValue');
			}
			if ($this->replacement !== null || $this->template !== null) {
				$variables[$name] = (string) $value;
			} else {
				$value = trim((string) $value);
				if (!preg_match('/^[+-]?(?:[0-9]+(?:[.,][0-9]*)?|[.,][0-9]+)(?:[eE][+-]?[0-9]+)?$/', $value)) {
					throw new InvalidArgumentException('ImportInvalidFormulaValue');
				}
				$value = (float) str_replace(',', '.', $value);
				if (!is_finite($value)) {
					throw new InvalidArgumentException('ImportInvalidFormulaValue');
				}
				$variables[$name] = $value;
			}
		}
		if ($this->template !== null) {
			$result = '';
			foreach ($this->template as $part) {
				$value = isset($part['column']) ? $variables[$part['column']] : $part['literal'];
				if (strlen($result) + strlen($value) > 65535) {
					throw new InvalidArgumentException('ImportFormulaResultTooLarge');
				}
				$result .= $value;
			}
			return $result;
		}
		if ($this->replacement !== null) {
			$value = reset($variables);
			list($search, $replacement) = $this->replacement;
			$length = strlen($value);
			if ($search !== '') {
				$length += substr_count($value, $search) * (strlen($replacement) - strlen($search));
			}
			if ($length > 65535) {
				throw new InvalidArgumentException('ImportFormulaResultTooLarge');
			}
			return str_replace($search, $replacement, $value);
		}
		$evaluator = new DolSafeEval(array());
		$value = $evaluator->evaluate($this->expression, $variables);
		if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value)) {
			throw new InvalidArgumentException('ImportInvalidFormulaValue');
		}
		if ($this->precision !== null) {
			$value = round($value, $this->precision, PHP_ROUND_HALF_UP);
		}
		$result = json_encode($value);
		if ($result === false) {
			throw new InvalidArgumentException('ImportInvalidFormulaValue');
		}
		return $result;
	}
}
