# frozen_string_literal: true

# Plaid describes inbound events as standalone schemas outside paths.
def webhook_schemas
  events = {}
  SCHEMAS.each do |name, schema|
    fields = schema.fetch('properties', {})
    next unless fields.key?('webhook_type') && fields.key?('webhook_code')
    next if name.end_with?('Request') || name == 'WebhookEvent'

    type, code = %w[webhook_type webhook_code].map do |field|
      literal = fields.fetch(field).fetch('description').delete('"`')
      raise "Review webhook discriminator #{name}" unless literal.match?(/\A[A-Z0-9_]+\z/)
      literal
    end

    # Six transaction codes also arrive for processors, with an account_id.
    # Fallback Auth events use an error string in place of a PlaidError object.
    variant = if name.start_with?('Processor') && type == 'TRANSACTIONS'
                'Processor'
              elsif name.start_with?('FallbackAuth')
                'Fallback'
              else
                ''
              end
    key = [type, code, variant]
    # The bank transfer and Auth documentation describes one identical payload.
    if name == 'BankTransfersEventsUpdateWebhookForAuth'
      raise name unless fields.keys.sort == SCHEMAS.fetch('BankTransfersEventsUpdateWebhook')['properties'].keys.sort
      next
    end
    raise "Ambiguous webhook #{name}" if events.key?(key)

    label = code.start_with?("#{type}_") ? code : "#{type}_#{code}"
    klass = variant + label.split('_').map(&:capitalize).join
    raise "Model collision #{klass}" if SCHEMAS.key?(klass)
    events[key] = [name, identifier(klass)]
  end
  events.sort.to_h
end

def generate_webhooks(files)
  events = webhook_schemas
  pending = []
  index = +<<~'TEXT'
    # Incoming webhook events

    See the [verification guide](webhooks.md). Classes live in `ChkltLabs\Plaid\Generated\Model`.

    | Type | Code | Event class | Plaid schema |
    | --- | --- | --- | --- |
  TEXT
  registry = HEADER + <<~'PHP'.gsub(/^    /, "\t")
    namespace ChkltLabs\Plaid\Generated;

    use ChkltLabs\Plaid\Webhooks\Webhook;

    /** @internal */
    final class WebhookMap
    {
        /** @var array<string,array<string,class-string<Webhook>>> */
        public const EVENTS = [
  PHP
  events.group_by { |(type, code, _), _| "#{type}/#{code}" }.each do |pair, entries|
    registry << "\t\t'#{pair}' => [\n"
    entries.each do |(type, code, variant), (name, klass)|
      file = "src/Generated/Model/#{klass}.php"
      raise file if files.key?(file)
      files[file] = model(name, false, pending, false, event: klass)
      registry << "\t\t\t'#{variant}' => Model\\#{klass}::class,\n"
      index << "| #{type} | #{code} | [#{klass}](../#{file}) | #{name} |\n"
    end
    registry << "\t\t],\n"
  end
  until pending.empty?
    name = pending.shift
    files["src/Generated/Model/#{name}.php"] ||= model(name, false, pending, false)
  end
  files['src/Generated/WebhookMap.php'] = registry + "\t];\n}\n"
  files['docs/webhook-events.md'] = index
  puts "#{events.size} typed webhook events"
end
