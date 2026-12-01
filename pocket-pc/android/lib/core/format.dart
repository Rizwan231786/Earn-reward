String formatDuration(Duration d) {
  final h = d.inHours;
  final m = d.inMinutes.remainder(60).toString().padLeft(2, '0');
  final s = d.inSeconds.remainder(60).toString().padLeft(2, '0');
  return h > 0 ? '$h:$m:$s' : '$m:$s';
}

String formatMinutes(int seconds) {
  final m = seconds ~/ 60;
  if (m < 60) return '$m min';
  return '${m ~/ 60} h ${m % 60} min';
}

String formatRam(int mb) => '${(mb / 1024).toStringAsFixed(mb % 1024 == 0 ? 0 : 1)} GB';

String formatDate(DateTime d) =>
    '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')} '
    '${d.hour.toString().padLeft(2, '0')}:${d.minute.toString().padLeft(2, '0')}';

const sessionStateLabels = {
  'validating': 'Checking your plan',
  'queued': 'Waiting for capacity',
  'provisioning': 'Creating your PC',
  'starting': 'Starting your PC',
  'booting': 'Windows is booting',
  'ready': 'Ready to connect',
  'connected': 'Connected',
  'stopping': 'Stopping',
  'stopped': 'Stopped',
  'failed': 'Failed',
};

const instanceStateLabels = {
  'none': 'Not created yet',
  'creating': 'Being created',
  'starting': 'Starting',
  'running': 'Running',
  'stopping': 'Stopping',
  'stopped': 'Stopped (storage kept)',
  'failed': 'Error',
  'deleting': 'Being deleted',
};
