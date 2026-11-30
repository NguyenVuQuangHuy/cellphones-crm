<?php
declare(strict_types=1);

function cps_imei_gemini(array $payload): array {
    $response = wp_remote_post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode(CPS_IMEI_GEMINI_MODEL).':generateContent', [
        'timeout'=>12, 'redirection'=>0,
        'headers'=>['Content-Type'=>'application/json','x-goog-api-key'=>CPS_IMEI_GEMINI_KEY],
        'body'=>wp_json_encode($payload),
    ]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response)!==200) {
        throw new RuntimeException('Gemini chưa phản hồi.');
    }
    return json_decode(wp_remote_retrieve_body($response),true)['candidates'][0]['content'] ?? [];
}

// Thay mã máy bằng bí danh trước khi gửi nội dung hội thoại cho Gemini.
function cps_imei_chat_text(string $text, array &$serials): string
{
    $text = preg_replace('/[\w.+-]+@[\w.-]+\.[a-z]{2,}/iu', '[email]', $text);
    $text = preg_replace_callback('/\b(?:IMEI-[\w-]+|\d{15}|(?:serial|imei)\s*[:#]?\s+[A-Z0-9][A-Z0-9_-]*\d[A-Z0-9_-]*)\b/iu', static function ($match) use (&$serials) {
        $serial = preg_replace('/^(?:serial|imei)\s*[:#]?\s+/iu', '', $match[0]);
        $alias = array_search($serial, $serials, true);
        if ($alias === false) {
            $alias = 'MAY_' . (count($serials) + 1);
            $serials[$alias] = $serial;
        }
        return $alias;
    }, $text);
    return preg_replace('/(?<!\d)(?:\+84|0084|0)(?:[ .-]?\d){9,10}(?!\d)/', '[điện thoại]', $text);
}

function cps_imei_chat_facts(string $name, array $args, array $serials): array
{
    switch ($name) {
        case 'lookup_imei':
        case 'get_repair_history':
            $alias = $args['device'] ?? '';
            if (!is_string($alias) || !isset($serials[$alias])) {
                return ['clarify' => 'Hỏi người dùng mã IMEI hoặc serial cụ thể.'];
            }
            $lookup = cps_imei_lookup($serials[$alias]);
            $facts = ['máy' => $alias, 'ngày đối chiếu' => $lookup['Ngày đối chiếu'], 'thời hạn' => $lookup['Thời hạn']];
            foreach ($lookup['Hồ sơ'] as $row) {
                $facts['hồ sơ'][] = ['ngày mua' => $row['purchase_date'], 'hết hạn' => $row['warranty_end'], 'nơi giao' => $row['branch_code']];
            }
            if (isset($lookup['Sửa chữa'])) {
                $facts['sửa chữa'] = [];
                foreach ($lookup['Sửa chữa'] as $repair) {
                    $facts['sửa chữa'][] = ['ngày' => $repair['create_date'], 'trạng thái' => $repair['state']];
                }
            }
            if (isset($lookup['Cảnh báo'])) {
                $facts['cảnh báo'] = $lookup['Cảnh báo'];
            }
            return $facts;
        case 'get_ticket_status':
            $id = cps_imei_id($args['id'] ?? null);
            $ticket = cps_imei_ticket($id);
            return ['ticket' => $id, 'trạng thái' => $ticket['stage_id'][1] ?? 'Chưa xác định'];
        case 'get_branch_inventory':
            $id = cps_imei_id($args['id'] ?? null);
            $branch = $args['branch'] ?? '';
            if (!is_string($branch) || !isset(CPS_IMEI_LOCATIONS[$branch])) {
                return ['clarify' => 'Hỏi chi nhánh cần tra cứu.'];
            }
            $stock = cps_imei_read('stock.quant', [['product_id', '=', $id], ['location_id', 'child_of', CPS_IMEI_LOCATIONS[$branch]]], ['quantity', 'reserved_quantity']);
            $quantity = array_sum(array_column($stock, 'quantity'));
            return ['biến thể' => $id, 'chi nhánh' => $branch, 'tồn thực tế' => $quantity,
                'chưa giữ chỗ' => $quantity - array_sum(array_column($stock, 'reserved_quantity'))];
        default:
            throw new DomainException('Chức năng tra cứu không hợp lệ.');
    }
}

function cps_imei_copilot(array $input): array
{
    cps_imei_config();
    $message = $input['message'] ?? '';
    if (!is_string($message) || trim($message) === '' || mb_strlen($message) > 1500) {
        throw new InvalidArgumentException('Nhập tin nhắn tối đa 1500 ký tự.');
    }
    if (!CPS_IMEI_GEMINI_KEY) {
        throw new DomainException('Quản trị viên cần đặt GEMINI_API_KEY trong .env để dùng chat.');
    }
    $key = 'cps_chat_' . get_current_user_id();
    $calls = (int) get_transient($key);
    if ($calls >= 8) {
        throw new DomainException('Hãy gửi lại sau một phút.');
    }
    set_transient($key, $calls + 1, 60);
    $serials = [];
    $contents = [];
    $history = $input['history'] ?? [];
    if (!is_array($history)) {
        throw new InvalidArgumentException('Lịch sử hội thoại không hợp lệ.');
    }
    foreach (array_slice($history, -8) as $turn) {
        if (!in_array($turn['role'] ?? '', ['user', 'model'], true) || !is_string($turn['text'] ?? null)) {
            throw new InvalidArgumentException('Tin nhắn trong hội thoại không hợp lệ.');
        }
        $text = cps_imei_chat_text(mb_substr($turn['text'], 0, 3000), $serials);
        $contents[] = ['role' => $turn['role'], 'parts' => [['text' => $text]]];
    }
    $contents[] = ['role' => 'user', 'parts' => [['text' => cps_imei_chat_text($message, $serials)]]];
    $device = ['device' => ['type' => 'STRING', 'description' => 'Bí danh MAY_n trong hội thoại']];
    $id = ['id' => ['type' => 'INTEGER', 'description' => 'ID Odoo do người dùng cung cấp']];
    $methods = [
        'lookup_imei' => ['Tra hồ sơ và thời hạn bảo hành', $device],
        'get_repair_history' => ['Tra lịch sử sửa chữa của máy', $device],
        'get_ticket_status' => ['Tra tiến độ Ticket', $id],
        'get_branch_inventory' => ['Tra tồn kho biến thể', $id + ['branch' => ['type' => 'STRING', 'enum' => array_keys(CPS_IMEI_LOCATIONS)]]],
    ];
    $functions = [];
    foreach ($methods as $name => [$description, $fields]) {
        $functions[] = ['name' => $name, 'description' => $description,
            'parameters' => ['type' => 'OBJECT', 'properties' => $fields, 'required' => array_keys($fields)]];
    }
    $payload = ['contents' => $contents, 'tools' => [['functionDeclarations' => $functions]],
        'systemInstruction' => ['parts' => [['text' => 'Trò chuyện bằng tiếng Việt. Trả lời câu hỏi chung trực tiếp. Với dữ liệu nghiệp vụ cụ thể, dùng hàm đọc và nêu căn cứ. Nếu thiếu mã, hỏi lại trong chat. Không bịa ID, không thay đổi dữ liệu hay quyết định sửa miễn phí.']]]];
    $response = cps_imei_gemini($payload);
    $replies = [];
    foreach ($response['parts'] ?? [] as $part) {
        if (isset($part['functionCall'])) {
            $call = $part['functionCall'];
            $reply = ['name' => $call['name'], 'response' => cps_imei_chat_facts($call['name'], $call['args'] ?? [], $serials)];
            if (isset($call['id'])) {
                $reply['id'] = $call['id'];
            }
            $replies[] = ['functionResponse' => $reply];
        }
    }
    if ($replies) {
        $payload['contents'][] = $response;
        $payload['contents'][] = ['role' => 'user', 'parts' => $replies];
        $payload['toolConfig'] = ['functionCallingConfig' => ['mode' => 'NONE']];
        $response = cps_imei_gemini($payload);
    }
    $answer = trim(implode("\n", array_column($response['parts'] ?? [], 'text')));
    if ($answer === '') {
        throw new DomainException('Gemini chưa trả lời được. Hãy gửi lại tin nhắn.');
    }
    return ['Trả lời' => strtr($answer, $serials)];
}
