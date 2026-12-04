class UserProfile {
  final String displayName;
  final String? country;
  final String performanceMode;
  UserProfile({required this.displayName, this.country, required this.performanceMode});
  factory UserProfile.fromJson(Map<String, dynamic> j) => UserProfile(
        displayName: j['display_name'] as String,
        country: j['country'] as String?,
        performanceMode: (j['performance_mode'] ?? 'auto') as String,
      );
}

class User {
  final String id;
  final String email;
  final bool emailVerified;
  final UserProfile? profile;
  final String? adminRole;
  User({required this.id, required this.email, required this.emailVerified, this.profile, this.adminRole});
  factory User.fromJson(Map<String, dynamic> j) => User(
        id: j['id'] as String,
        email: j['email'] as String,
        emailVerified: (j['email_verified'] ?? false) as bool,
        profile: j['profile'] == null ? null : UserProfile.fromJson(j['profile'] as Map<String, dynamic>),
        adminRole: j['admin_role'] as String?,
      );
  String get displayName => profile?.displayName ?? email;
}

class Plan {
  final String code;
  final String name;
  final String description;
  final bool isFree;
  final String priceAmount;
  final String currency;
  final String billingPeriod;
  final int vcpus;
  final int ramMb;
  final int storageGb;
  final int? dailyMinutes;
  final int maxSessionMinutes;
  final List<String> features;
  final String? googlePlayProductId;

  Plan.fromJson(Map<String, dynamic> j)
      : code = j['code'] as String,
        name = j['name'] as String,
        description = j['description'] as String,
        isFree = j['is_free'] as bool,
        priceAmount = j['price_amount'].toString(),
        currency = j['currency'] as String,
        billingPeriod = j['billing_period'] as String,
        vcpus = j['vcpus'] as int,
        ramMb = j['ram_mb'] as int,
        storageGb = j['storage_gb'] as int,
        dailyMinutes = j['daily_minutes'] as int?,
        maxSessionMinutes = j['max_session_minutes'] as int,
        features = ((j['features'] as List?) ?? const []).map((e) => e.toString()).toList(),
        googlePlayProductId = j['google_play_product_id'] as String?;

  String get ramLabel => '${(ramMb / 1024).toStringAsFixed(ramMb % 1024 == 0 ? 0 : 1)} GB RAM';
}

DateTime? _dt(Object? v) => v == null ? null : DateTime.parse(v as String).toLocal();

class Subscription {
  final String status;
  final String source;
  final DateTime periodStart;
  final DateTime? periodEnd;
  final bool cancelAtPeriodEnd;
  final Plan plan;
  Subscription.fromJson(Map<String, dynamic> j)
      : status = j['status'] as String,
        source = j['source'] as String,
        periodStart = _dt(j['current_period_start'])!,
        periodEnd = _dt(j['current_period_end']),
        cancelAtPeriodEnd = (j['cancel_at_period_end'] ?? false) as bool,
        plan = Plan.fromJson(j['plan'] as Map<String, dynamic>);
}

class UsageSummary {
  final int todaySeconds;
  final int monthSeconds;
  final int? dailyLimitMinutes;
  final int? monthlyLimitMinutes;
  final int? remainingTodayMinutes;
  final int? remainingMonthMinutes;
  final int? remainingMinutes;
  final DateTime resetsAt;
  UsageSummary.fromJson(Map<String, dynamic> j)
      : todaySeconds = j['today_seconds'] as int,
        monthSeconds = j['month_seconds'] as int,
        dailyLimitMinutes = j['daily_limit_minutes'] as int?,
        monthlyLimitMinutes = j['monthly_limit_minutes'] as int?,
        remainingTodayMinutes = j['remaining_today_minutes'] as int?,
        remainingMonthMinutes = j['remaining_month_minutes'] as int?,
        remainingMinutes = j['remaining_minutes'] as int?,
        resetsAt = _dt(j['resets_at'])!;
}

class CloudInstance {
  final String provider;
  final bool isSimulated;
  final String region;
  final String instanceSize;
  final int vcpus;
  final int ramMb;
  final int storageGb;
  final String osImage;
  final String state;
  final String? stateReason;
  final DateTime? lastStateChangeAt;
  CloudInstance.fromJson(Map<String, dynamic> j)
      : provider = j['provider'] as String,
        isSimulated = j['is_simulated'] as bool,
        region = j['region'] as String,
        instanceSize = j['instance_size'] as String,
        vcpus = j['vcpus'] as int,
        ramMb = j['ram_mb'] as int,
        storageGb = j['storage_gb'] as int,
        osImage = j['os_image'] as String,
        state = j['state'] as String,
        stateReason = j['state_reason'] as String?,
        lastStateChangeAt = _dt(j['last_state_change_at']);
}

class PcSession {
  final String id;
  final String state;
  final DateTime requestedAt;
  final DateTime? readyAt;
  final DateTime? connectedAt;
  final DateTime? endedAt;
  final int billableSeconds;
  final String? stopReason;
  final String? failureReason;
  final String? performanceMode;
  final int progress;
  final String? statusMessage;
  PcSession.fromJson(Map<String, dynamic> j)
      : id = j['id'] as String,
        state = j['state'] as String,
        requestedAt = _dt(j['requested_at'])!,
        readyAt = _dt(j['ready_at']),
        connectedAt = _dt(j['connected_at']),
        endedAt = _dt(j['ended_at']),
        billableSeconds = j['billable_seconds'] as int,
        stopReason = j['stop_reason'] as String?,
        failureReason = j['failure_reason'] as String?,
        performanceMode = j['performance_mode'] as String?,
        progress = (j['progress'] ?? 0) as int,
        statusMessage = j['status_message'] as String?;
}

class PcStatus {
  final bool provisioningAvailable;
  final String? unavailableReason;
  final String? maintenanceMessage;
  final CloudInstance? instance;
  final PcSession? activeSession;
  final Plan? plan;
  final UsageSummary usage;
  final DateTime serverTime;
  PcStatus.fromJson(Map<String, dynamic> j)
      : provisioningAvailable = j['provisioning_available'] as bool,
        unavailableReason = j['unavailable_reason'] as String?,
        maintenanceMessage = j['maintenance_message'] as String?,
        instance = j['instance'] == null ? null : CloudInstance.fromJson(j['instance'] as Map<String, dynamic>),
        activeSession = j['active_session'] == null ? null : PcSession.fromJson(j['active_session'] as Map<String, dynamic>),
        plan = j['plan'] == null ? null : Plan.fromJson(j['plan'] as Map<String, dynamic>),
        usage = UsageSummary.fromJson(j['usage'] as Map<String, dynamic>),
        serverTime = _dt(j['server_time'])!;

  /// Plain-language reason START PC is unavailable. Never claims a machine exists.
  String get unavailableText {
    switch (unavailableReason) {
      case 'maintenance':
        return maintenanceMessage ?? 'Pocket PC is under maintenance. Please try again later.';
      case 'provisioning_disabled':
      case 'provider_not_configured':
      case 'licensing_not_acknowledged':
        return 'Cloud PCs are not yet available in your region. We will notify you when START PC is enabled.';
      case 'host_reserved':
        return 'This Pocket PC server has a single Windows desktop that is reserved for its owner.';
      case 'quota_exhausted':
        return "You've used today's minutes. Your allowance resets at midnight UTC, or upgrade for more time.";
      case 'no_subscription':
        return 'You have no active plan. Choose a plan to start your PC.';
      default:
        return 'START PC is unavailable right now.';
    }
  }
}

class AppNotification {
  final String id;
  final DateTime createdAt;
  final String kind;
  final String title;
  final String body;
  final DateTime? readAt;
  AppNotification.fromJson(Map<String, dynamic> j)
      : id = j['id'] as String,
        createdAt = _dt(j['created_at'])!,
        kind = j['kind'] as String,
        title = j['title'] as String,
        body = j['body'] as String,
        readAt = _dt(j['read_at']);
}

class SupportTicket {
  final String id;
  final DateTime createdAt;
  final String category;
  final String subject;
  final String message;
  final String status;
  final String? adminReply;
  SupportTicket.fromJson(Map<String, dynamic> j)
      : id = j['id'] as String,
        createdAt = _dt(j['created_at'])!,
        category = j['category'] as String,
        subject = j['subject'] as String,
        message = j['message'] as String,
        status = j['status'] as String,
        adminReply = j['admin_reply'] as String?;
}
