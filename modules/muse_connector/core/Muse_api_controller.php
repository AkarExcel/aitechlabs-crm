<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Base for the API controllers. No admin session is used or needed: every request except the health check must carry a
 * live token with the right scope. Later phases extend this class.
 */
class Muse_api_controller extends App_Controller
{
    protected const RATE_LIMIT = 60;
    protected const MAX_BODY = 65536;

    protected $token = null;
    protected $body_summary = '';
    private $brought_cookie = false;

    public function __construct()
    {
        parent::__construct();

        @ini_set('display_errors', '0');
        $this->load->model('muse_connector/muse_tokens_model');
        // a failed query must come back as a JSON error, not an HTML error page
        $this->db->db_debug = false;

        // The API uses no session. It is put away before anything else, so signing in as staff for a write (act_as) lives
        // only in this request's memory and can never be saved or reused. A session made just for this request is thrown
        // away; one the caller already had (someone opening an API address in a signed-in browser) is left as it was.
        $this->brought_cookie = isset($_COOKIE[$this->config->item('sess_cookie_name')]);
        if (session_status() === PHP_SESSION_ACTIVE) {
            $this->brought_cookie ? session_write_close() : $this->session->sess_destroy();
        }
        $_SESSION = [];
        $this->drop_new_cookie();
    }

    private function drop_new_cookie()
    {
        if (!$this->brought_cookie) {
            header_remove('Set-Cookie');
        }
    }

    /**
     * Lets the CRM's own task, lead and client functions run as the administrator who issued the token, so records,
     * notifications and permission checks are the same as when that person does it on screen.
     */
    protected function act_as_token_staff()
    {
        if (session_status() === PHP_SESSION_ACTIVE || !is_admin($this->token->staff_id)) {
            $this->error(403, 'forbidden', 'Changes can only be made with a token issued by an administrator.');
        }
        $_SESSION['staff_user_id']   = (int) $this->token->staff_id;
        $_SESSION['staff_logged_in'] = true;
    }

    /** Every route goes through here, so no action can forget the checks. */
    public function _remap($method, $params = [])
    {
        try {
            // Perfex still serves the addresses of a deactivated module, so refuse here
            if (!$this->app_modules->is_active('muse_connector')) {
                $this->error(404, 'not_found', 'This API is switched off.');
            }
            $this->require_https();
            $rules = $this->rules();
            if (!isset($rules[$method])) {
                $this->error(404, 'not_found', 'No such endpoint.');
            }
            $rule = $rules[$method];
            $verb = strtoupper($this->input->method());
            if (!array_key_exists($verb, $rule['verbs'])) {
                header('Allow: ' . implode(', ', array_keys($rule['verbs'])));
                $this->error(405, 'method_not_allowed', 'This method is not allowed here.');
            }
            if ($rule['verbs'][$verb] !== null) {
                $this->authenticate($rule['verbs'][$verb], $rule['group']);
            }
            call_user_func_array([$this, $method], $params);
        } catch (\Throwable $e) {
            log_message('error', 'muse_connector: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            $this->error(500, 'server_error', 'Something went wrong on the server.');
        }
    }

    /** method => ['group' => ..., 'verbs' => [HTTP verb => required scope, or null for no token]] */
    protected function rules()
    {
        return [];
    }

    private function require_https()
    {
        if (is_https()) {
            return;
        }
        // plain HTTP is only for testing on the server itself; a request passed on by a proxy does not count
        if (in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true) && empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return;
        }
        $this->error(403, 'https_required', 'Use HTTPS.');
    }

    private function bearer_token()
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ($header === '' && function_exists('apache_request_headers')) {
            foreach (apache_request_headers() as $name => $value) {
                if (strcasecmp($name, 'Authorization') === 0) {
                    $header = $value;
                }
            }
        }
        if (preg_match('/^Bearer\s+(\S+)$/i', trim($header), $m)) {
            return $m[1];
        }

        // for hosts that remove the Authorization header before PHP sees it
        return trim((string) ($_SERVER['HTTP_X_MUSE_TOKEN'] ?? ''));
    }

    private function authenticate($scope, $group)
    {
        $sent  = $this->bearer_token();
        $token = $sent === '' ? null : $this->muse_tokens_model->find($sent);
        if (!$token) {
            header('WWW-Authenticate: Bearer');
            $this->error(401, 'unauthenticated', 'A valid token is required.');
        }
        $this->token = $token;

        $hits = $this->muse_tokens_model->hit($token->id);
        header('X-RateLimit-Limit: ' . self::RATE_LIMIT);
        header('X-RateLimit-Remaining: ' . max(0, self::RATE_LIMIT - $hits));
        if ($hits > self::RATE_LIMIT) {
            header('Retry-After: ' . (60 - (time() % 60)));
            $this->error(429, 'rate_limited', 'Too many requests. Try again shortly.');
        }
        $this->muse_tokens_model->used($token->id);

        if (!$this->can($scope)) {
            $this->error(403, 'missing_scope', 'This token does not have the scope ' . $scope . '.');
        }
        if (!muse_connector_group_enabled($scope === 'business:write' ? 'writes' : $group)) {
            $this->error(404, 'not_found', 'This group of endpoints is switched off.');
        }
    }

    protected function can($scope)
    {
        return $this->token && in_array($scope, explode(',', $this->token->scopes), true);
    }

    /** The JSON object sent with a write. */
    protected function body()
    {
        $raw = (string) file_get_contents('php://input');
        if (strlen($raw) > self::MAX_BODY) {
            $this->error(422, 'validation_failed', 'The request body is too large.');
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data !== [] && array_keys($data) === range(0, count($data) - 1))) {
            $this->error(422, 'validation_failed', 'Send a JSON object in the request body.');
        }

        // kept for the audit log, without anything that looks like a secret
        $logged = [];
        foreach ($data as $key => $value) {
            $logged[$key] = preg_match('/token|password|secret|authorization/i', (string) $key) ? '[hidden]' : $value;
        }
        $this->body_summary = preg_replace('/muse_[0-9a-f]{64}/', '[hidden]', (string) json_encode($logged, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $data;
    }

    /* ---------------- body fields ---------------- */

    /** Text from the body, trimmed. '' when absent. Adds to $errors when it is not text or too long. */
    protected function text_field(array $in, $name, $max, array &$errors, $required = false)
    {
        $value = $in[$name] ?? '';
        if (!is_string($value) || mb_strlen(trim($value)) > $max || ($required && trim($value) === '')) {
            $errors[$name] = ($required ? 'required, ' : '') . "text of up to $max characters";

            return '';
        }

        return trim($value);
    }

    protected function reject_unknown(array $in, array $known, array &$errors, array $hints = [])
    {
        foreach (array_diff(array_keys($in), $known) as $name) {
            $errors[$name] = $hints[$name] ?? 'not a recognised field';
        }
    }

    protected function check(array $errors)
    {
        if ($errors) {
            $this->error(422, 'validation_failed', 'Some fields are missing or not valid.', $errors);
        }
    }

    protected function date_param($name)
    {
        $value = $this->query($name);
        if ($value === '') {
            return null;
        }
        $time = $this->parse_time($value);
        if ($time === false) {
            $this->error(422, 'validation_failed', "$name must be a date (YYYY-MM-DD).", [$name => 'invalid']);
        }

        return $time;
    }

    protected function search_param()
    {
        $search = $this->query('search');
        if (mb_strlen($search) > 100) {
            $this->error(422, 'validation_failed', 'search is limited to 100 characters.', ['search' => 'too long']);
        }

        return $search;
    }

    /** One page of a list built in PHP. */
    protected function paginate_array(array $rows, array $extra_meta = [])
    {
        list($page, $per_page) = $this->paging();
        $total = count($rows);
        $this->respond(200, ['data' => array_slice($rows, ($page - 1) * $per_page, $per_page),
            'meta' => ['page' => $page, 'per_page' => $per_page, 'total' => $total, 'total_pages' => (int) ceil($total / $per_page)] + $extra_meta]);
    }

    protected function need_module($module, $table, $what)
    {
        if (!muse_connector_has($module, $table)) {
            $this->error(501, 'not_available', "This CRM has no $what.");
        }
    }

    /* ---------------- query parameters ---------------- */

    protected function query($name)
    {
        $value = $this->input->get($name);

        return is_string($value) ? trim($value) : '';
    }

    protected function int_param($name, $default, $min, $max)
    {
        $value = $this->query($name);
        if ($value === '') {
            return $default;
        }
        if (!ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
            $this->error(422, 'validation_failed', "$name must be a whole number from $min to $max.", [$name => 'out of range']);
        }

        return (int) $value;
    }

    protected function choice_param($name, array $choices, $default)
    {
        $value = $this->query($name);
        if ($value === '') {
            return $default;
        }
        if (!in_array($value, $choices, true)) {
            $this->error(422, 'validation_failed', "$name must be one of: " . implode(', ', $choices) . '.', [$name => 'not allowed']);
        }

        return $value;
    }

    protected function paging()
    {
        return [$this->int_param('page', 1, 1, 1000000), $this->int_param('per_page', 100, 1, 500)];
    }

    /** A date or date-time from a request, as the CRM stores it. Returns false when it cannot be read. */
    protected function parse_time($value)
    {
        $value = trim((string) $value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+\-]\d{2}:?\d{2})?)?$/', $value) || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            return false;
        }
        try {
            $date = new DateTime($value);
        } catch (\Exception $e) {
            return false;
        }

        return $date->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }

    /* ---------------- responses ---------------- */

    protected function paginated(array $rows, $total, $page, $per_page)
    {
        $this->respond(200, ['data' => $rows, 'meta' => ['page' => $page, 'per_page' => $per_page, 'total' => $total, 'total_pages' => (int) ceil($total / $per_page)]]);
    }

    protected function error($status, $code, $message, array $fields = [])
    {
        $error = ['code' => $code, 'message' => $message];
        if ($fields) {
            $error['fields'] = $fields;
        }
        $this->respond($status, ['error' => $error]);
    }

    /** Sends the answer and ends the request. Every write attempt made with a valid token is recorded first. */
    protected function respond($status, $payload)
    {
        if ($this->token && !in_array(strtoupper($this->input->method()), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $this->muse_tokens_model->audit($this->token, strtoupper($this->input->method()), uri_string(), $this->body_summary, $status);
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        $this->drop_new_cookie();
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
