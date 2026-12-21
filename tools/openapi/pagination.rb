# frozen_string_literal: true

# Derive only collection operations with an explicit continuation mechanism.
# Sync change sets have three collections and require a separate restart protocol.
def generate_pagination(files, operations)
  code = HEADER + "namespace ChkltLabs\\Plaid\\Generated;\n\n/** @internal */\nfinal class PaginationMap\n{\n\tpublic const OPERATIONS = [\n"
  operations.each do |op|
    next unless op[:request] && op[:response]
    request = expand(SCHEMAS.fetch(op[:request])).fetch('properties', {})
    response = expand(SCHEMAS.fetch(op[:response])).fetch('properties', {})
    next if response.key?('added') && response.key?('removed')

    options = expand(request.fetch('options', {})).fetch('properties', {})
    nested = options.key?('offset')
    key = %w[cursor offset after_id].find { |k| (nested ? options : request).key?(k) }
    next unless key

    lists = response.select { |_, v| expand(v)['type'] == 'array' }.keys
    collection = (lists & %w[activities transactions investment_transactions]).first
    collection ||= lists.first if lists.one?
    raise "Review pagination for #{op[:id]}" unless collection && op[:parameters].empty?
    total = response.keys.find { |k| k == 'total' || k == "total_#{collection}" }
    continuation = key == 'cursor' ? (response.key?('next_cursor') ? 'next_cursor' : 'cursor') : total
    raise op[:id] if key == 'cursor' && !response.key?(continuation)
    code << "\t\t'#{op[:id]}' => ['#{op[:path][1..]}', '#{nested ? 'options.offset' : key}', '#{collection}', '#{continuation}'],\n"
  end
  files['src/Generated/PaginationMap.php'] = code + "\t];\n}\n"
end
