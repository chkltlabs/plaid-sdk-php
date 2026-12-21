# frozen_string_literal: true

# PlaidError.error_code is an open string. Supplement example codes with
# documented common errors used by the SDK. Keep tryFrom available for unknowns.
COMMON_ERRORS = %w[
  ACCESS_NOT_GRANTED INSTITUTION_DOWN INSTITUTION_NOT_AVAILABLE INSTITUTION_NOT_RESPONDING
  INTERNAL_SERVER_ERROR INVALID_ACCESS_TOKEN INVALID_API_KEYS INVALID_FIELD INVALID_LINK_TOKEN
  INVALID_PUBLIC_TOKEN ITEM_LOGIN_REQUIRED ITEM_NOT_FOUND PRODUCT_NOT_READY RATE_LIMIT_EXCEEDED
  TRANSACTIONS_SYNC_MUTATION_DURING_PAGINATION USER_PERMISSION_REVOKED
].freeze

def generate_values(files)
  events = webhook_schemas.keys
  codes = SCHEMAS.values.flat_map do |schema|
    schema.fetch('x-examples', {}).values.filter_map do |example|
      next unless example.is_a?(Hash)
      example['error_code'] || (example['error'].is_a?(Hash) && example['error']['error_code'])
    end
  end
  groups = {
    'Products' => SCHEMAS.fetch('Products').fetch('enum'),
    'CountryCode' => SCHEMAS.fetch('CountryCode').fetch('enum'),
    'WebhookType' => events.map(&:first),
    'WebhookCode' => events.map { |e| e[1] },
    'PlaidErrorCode' => COMMON_ERRORS + codes.grep(/\A[A-Z][A-Z_0-9]+\z/) + SCHEMAS.fetch('SandboxForceProductErrorCode').fetch('enum')
  }
  groups.each do |name, values|
    pairs = values.uniq.sort.map do |value|
      raise value unless value.match?(/\A[a-zA-Z0-9_]+\z/)
      key = name == 'CountryCode' ? value : value.split('_').map(&:capitalize).join
      [identifier(key), value]
    end
    raise name if pairs.to_h.size != pairs.size
    constants = HEADER + "namespace ChkltLabs\\Plaid\\Generated;\n\nfinal class #{name}\n{\n"
    enum = HEADER + "namespace ChkltLabs\\Plaid\\Generated\\Enums;\n\nenum #{name}: string\n{\n"
    pairs.each do |key, value|
      constants << "\tpublic const #{key} = '#{value}';\n"
      enum << "\tcase #{key} = '#{value}';\n"
    end
    files["src/Generated/#{name}.php"] = constants + "}\n"
    files["src/Generated/Enums/#{name}.php"] = enum + "}\n"
  end
end

def constraint_rules(node)
  schema = expand(node)
  rules = schema.slice('minimum', 'maximum', 'minLength', 'maxLength', 'minItems', 'maxItems', 'uniqueItems', 'pattern')
  rules['format'] = schema['format'] if %w[date date-time uri url uuid email].include?(schema['format'])
  if schema['items']
    items = constraint_rules(schema['items'])
    rules['items'] = items unless items.empty?
  end
  rules
end

def php_literal(value)
  case value
  when Hash then '[' + value.map { |k, v| "#{php_literal(k)} => #{php_literal(v)}" }.join(', ') + ']'
  when String
    raise value if value.match?(/['\\\r\n]/)
    "'#{value}'"
  when Integer, Float, TrueClass, FalseClass then value.to_s
  else raise value.inspect
  end
end

def generate_rules(files, operations)
  roots = operations.select { |op| op[:request] }
  rules = HEADER + "namespace ChkltLabs\\Plaid\\Generated;\n\n/** @internal */\nfinal class RequestRules\n{\n"
  rules << "\t/** @var array<string,class-string<\\ChkltLabs\\Plaid\\Internal\\SchemaModel>> */\n\tpublic const MODELS = [\n"
  roots.each { |op| rules << "\t\t'#{op[:path][1..]}' => Model\\#{op[:request]}::class,\n" }
  rules << "\t];\n\n\t/** @var array<string,array<string,array>> */\n\tpublic const FIELDS = [\n"
  pending = roots.map { |op| op[:request] }
  seen = Set.new
  until pending.empty?
    name = pending.shift
    next unless seen.add?(name)
    schema = expand(SCHEMAS.fetch(name))
    (schema.dig('discriminator', 'mapping') || {}).each_value { |v| pending << v.split('/').last }
    fields = schema.fetch('properties', {}).transform_values do |field|
      describe(field, pending)
      constraint_rules(field)
    end.reject { |_, v| v.empty? }
    next if fields.empty?
    rules << "\t\tModel\\#{identifier(name)}::class => [\n"
    fields.each { |key, value| rules << "\t\t\t#{php_literal(key)} => #{php_literal(value)},\n" }
    rules << "\t\t],\n"
  end
  files['src/Generated/RequestRules.php'] = rules + "\t];\n}\n"
end
