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
        features = ((j['features'] as List?) ?? const []).map((e) => e.toString()).toList();

  String get ramLabel => '${(ramMb / 1024).toStringAsFixed(ramMb % 1024 == 0 ? 0 : 1)} GB RAM';
}
