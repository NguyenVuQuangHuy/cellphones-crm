<?php
declare(strict_types=1);

final class CPS_IMEI_Chat_Exception extends RuntimeException {}

function cps_imei_gemini(array $payload): array {
    $response = wp_remote_post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode(CPS_IMEI_GEMINI_MODEL).':generateContent', [
        'timeout'=>30, 'redirection'=>0,
        'headers'=>['Content-Type'=>'application/json','x-goog-api-key'=>CPS_IMEI_GEMINI_KEY],
        'body'=>wp_json_encode($payload),
    ]);
    if (is_wp_error($response)) {
        throw new CPS_IMEI_Chat_Exception('Chưa kết nối được với Gemini. Vui lòng thử lại.', 502);
    }
    $status = wp_remote_retrieve_response_code($response);
    $body = json_decode(wp_remote_retrieve_body($response), true);
    if ($status === 429) {
        $message = 'Gemini đã giới hạn lượt gọi của dự án.';
        foreach ($body['error']['details'] ?? [] as $detail) {
            if (($detail['@type'] ?? '') === 'type.googleapis.com/google.rpc.RetryInfo'
                && preg_match('/^(\d+(?:\.\d+)?)s$/D', $detail['retryDelay'] ?? '', $match)) {
                throw new CPS_IMEI_Chat_Exception($message . ' Thử lại sau ' . max(1, (int) ceil((float) $match[1])) . ' giây.', 429);
            }
        }
        throw new CPS_IMEI_Chat_Exception($message . ' Quản trị viên có thể kiểm tra hạn mức trong Google AI Studio.', 429);
    }
    if ($status !== 200) {
        $message = match ($status) {
            400 => 'Gemini từ chối yêu cầu. Quản trị viên cần kiểm tra khóa API và cấu hình mô hình.',
            401, 403 => 'Gemini từ chối truy cập. Quản trị viên cần kiểm tra khóa API và quyền của dự án.',
            404 => 'Gemini không tìm thấy mô hình đã cấu hình. Quản trị viên cần kiểm tra CPS_IMEI_GEMINI_MODEL.',
            default => 'Dịch vụ Gemini hiện chưa phản hồi được. Vui lòng thử lại sau.',
        };
        throw new CPS_IMEI_Chat_Exception($message, 502);
    }
    return $body['candidates'][0]['content'] ?? [];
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
        case 'get_warranty_summary':
            return cps_imei_warranty_summary();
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
    $serials = [];
    $contents = [];
    $history = $input['history'] ?? [];
    if (!is_array($history)) {
        throw new InvalidArgumentException('Lịch sử hội thoại không hợp lệ.');
    }
    foreach (array_slice($history, -24) as $turn) {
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
    $functions = [['name' => 'get_warranty_summary',
        'description' => 'Đếm toàn bộ hồ sơ bảo hành đã đồng bộ và trả số lượng từng chi nhánh. Dùng cho câu hỏi tổng số, so sánh hoặc tỷ lệ giữa các chi nhánh. Không cần IMEI.']];
    foreach ($methods as $name => [$description, $fields]) {
        $functions[] = ['name' => $name, 'description' => $description,
            'parameters' => ['type' => 'OBJECT', 'properties' => $fields, 'required' => array_keys($fields)]];
    }
    $instruction = <<<'PROMPT'
Bạn là trợ lý hội thoại cho nhân viên. Trò chuyện tự nhiên bằng tiếng Việt hoặc ngôn ngữ người dùng yêu cầu.
Với câu hỏi kiến thức, lập luận, tính toán, viết lách hay lên kế hoạch, trả lời trực tiếp theo mục tiêu của người hỏi. Khi có ích, giải thích ngắn gọn bằng lý do, phép tính hoặc ví dụ. Với lời chào, chào lại ngắn gọn.
Dựa vào các lượt trước để hiểu những cách nói như “còn bên đó?”, “tại sao?” hoặc “tính tỷ lệ giúp tôi”. Hỏi lại khi thật sự thiếu thông tin để tiếp tục.
Với số liệu nội bộ, lấy dữ kiện từ công cụ đọc phù hợp rồi trả lời kết quả trước, nêu nguồn và thời điểm nếu có. Dùng thống kê hồ sơ cho câu hỏi tổng hợp. Chỉ hỏi IMEI/serial khi người dùng muốn tra một máy cụ thể; bí danh MAY_n dùng nội bộ. Có thể kết hợp dữ kiện để tính toán, so sánh và giải thích.
Phân biệt dữ kiện đã tra được với suy luận. Nếu công cụ hiện có không cung cấp dữ kiện cần thiết, nói rõ phần còn thiếu. Không tự đặt số liệu, mã chứng từ hay nguyên nhân nghiệp vụ. Không thay đổi dữ liệu hoặc quyết định sửa miễn phí.
PROMPT;
    $payload = ['contents' => $contents, 'tools' => [['functionDeclarations' => $functions]],
        'systemInstruction' => ['parts' => [['text' => $instruction]]]];
    $key = 'cps_chat_times_' . get_current_user_id();
    $now = time();
    $recent = array_values(array_filter(get_transient($key) ?: [], static fn(int $sent) => $sent > $now - 60));
    if (count($recent) >= 8) {
        $wait = $recent[0] + 60 - $now;
        throw new CPS_IMEI_Chat_Exception("Bạn đã gửi 8 tin trong một phút. Có thể gửi tiếp sau {$wait} giây.", 429);
    }
    $recent[] = $now;
    set_transient($key, $recent, 60);
    for ($round = 0; $round <= 2; $round++) {
        if ($round === 2) {
            $payload['toolConfig'] = ['functionCallingConfig' => ['mode' => 'NONE']];
        }
        $response = cps_imei_gemini($payload);
        $replies = [];
        foreach ($response['parts'] ?? [] as $index => $part) {
            if (!isset($part['functionCall']) || $round === 2) {
                continue;
            }
            $call = $part['functionCall'];
            $reply = ['name' => $call['name'], 'response' => cps_imei_chat_facts($call['name'], $call['args'] ?? [], $serials)];
            // Gemini expects an object even for a function with no arguments.
            $response['parts'][$index]['functionCall']['args'] = (object) ($call['args'] ?? []);
            if (isset($call['id'])) {
                $reply['id'] = $call['id'];
            }
            $replies[] = ['functionResponse' => $reply];
        }
        if (!$replies) {
            break;
        }
        $payload['contents'][] = $response;
        $payload['contents'][] = ['role' => 'user', 'parts' => $replies];
    }
    $visible = array_filter($response['parts'] ?? [], static fn(array $part) => empty($part['thought']));
    $answer = trim(implode("\n", array_column($visible, 'text')));
    if ($answer === '') {
        throw new DomainException('Gemini chưa trả lời được. Hãy gửi lại tin nhắn.');
    }
    return ['Trả lời' => strtr($answer, $serials)];
}
