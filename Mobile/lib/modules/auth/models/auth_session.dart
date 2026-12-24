import '../../../core/api/api_config.dart';

class AuthUser {
  const AuthUser({
    required this.id,
    required this.employeeId,
    required this.loginId,
    required this.role,
    required this.roleLabel,
    required this.mustChangePassword,
    required this.permissions,
    this.name,
    this.canViewProductionCosts = false,
    this.profilePhotoUrl,
  });

  final int id;
  final int employeeId;
  final String loginId;
  final String? name;
  final String role;
  final String roleLabel;
  final bool mustChangePassword;
  final List<String> permissions;
  final bool canViewProductionCosts;
  final String? profilePhotoUrl;

  factory AuthUser.fromJson(Map<String, dynamic> json) {
    final permissions =
        (json['permissions'] as List?)?.map((item) => '$item').toList() ??
            const [];
    final canViewCosts = json['can_view_production_costs'] == true ||
        permissions.contains('production_cost_view');

    return AuthUser(
      id: _asInt(json['id']),
      employeeId: _asInt(json['employee_id']),
      loginId: _asString(json['login_id']),
      name: _asNullableString(json['name']),
      role: _asString(json['role'], fallback: 'employee'),
      roleLabel: _asString(json['role_label'], fallback: 'Employee'),
      mustChangePassword: json['must_change_password'] == true,
      permissions: permissions,
      canViewProductionCosts: canViewCosts,
      profilePhotoUrl: ApiConfig.migrateLegacyUrl(
        _asNullableString(json['profile_photo_url']),
      ),
    );
  }

  AuthUser copyWith({
    int? id,
    int? employeeId,
    String? loginId,
    String? name,
    String? role,
    String? roleLabel,
    bool? mustChangePassword,
    List<String>? permissions,
    bool? canViewProductionCosts,
    String? profilePhotoUrl,
    bool clearProfilePhoto = false,
  }) =>
      AuthUser(
        id: id ?? this.id,
        employeeId: employeeId ?? this.employeeId,
        loginId: loginId ?? this.loginId,
        name: name ?? this.name,
        role: role ?? this.role,
        roleLabel: roleLabel ?? this.roleLabel,
        mustChangePassword: mustChangePassword ?? this.mustChangePassword,
        permissions: permissions ?? this.permissions,
        canViewProductionCosts:
            canViewProductionCosts ?? this.canViewProductionCosts,
        profilePhotoUrl: clearProfilePhoto
            ? null
            : (profilePhotoUrl ?? this.profilePhotoUrl),
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'employee_id': employeeId,
        'login_id': loginId,
        'name': name,
        'role': role,
        'role_label': roleLabel,
        'must_change_password': mustChangePassword,
        'permissions': permissions,
        'can_view_production_costs': canViewProductionCosts,
        'profile_photo_url': profilePhotoUrl,
      };
}

class EmployeeProfile {
  const EmployeeProfile({
    required this.id,
    required this.employeeCode,
    required this.fullName,
    required this.mobile,
    this.email,
    required this.department,
    required this.designation,
    this.staffRole,
    this.staffRoleLabel,
    this.reportingManager,
    required this.baseLocation,
    this.joiningDate,
    this.profilePhotoUrl,
    required this.active,
  });

  final int id;
  final String employeeCode;
  final String fullName;
  final String mobile;
  final String? email;
  final String department;
  final String designation;
  final String? staffRole;
  final String? staffRoleLabel;
  final String? reportingManager;
  final String baseLocation;
  final String? joiningDate;
  final String? profilePhotoUrl;
  final bool active;

  factory EmployeeProfile.fromJson(Map<String, dynamic> json) =>
      EmployeeProfile(
        id: _asInt(json['id']),
        employeeCode: _asString(json['employee_code']),
        fullName: _asString(json['full_name']),
        mobile: _asString(json['mobile']),
        email: _asNullableString(json['email']),
        // Live API often returns null for these optional HR fields.
        department: _asString(json['department']),
        designation: _asString(json['designation']),
        staffRole: _asNullableString(json['staff_role']),
        staffRoleLabel: _asNullableString(json['staff_role_label']),
        reportingManager: _asNullableString(json['reporting_manager']),
        baseLocation: _asString(json['base_location']),
        joiningDate: _asNullableString(json['joining_date']),
        profilePhotoUrl: ApiConfig.migrateLegacyUrl(
          _asNullableString(json['profile_photo_url']),
        ),
        active: json['active'] == true,
      );

  factory EmployeeProfile.empty({String name = ''}) => EmployeeProfile(
        id: 0,
        employeeCode: '',
        fullName: name,
        mobile: '',
        department: '',
        designation: '',
        baseLocation: '',
        active: true,
      );

  EmployeeProfile copyWith({
    int? id,
    String? employeeCode,
    String? fullName,
    String? mobile,
    String? email,
    String? department,
    String? designation,
    String? staffRole,
    String? staffRoleLabel,
    String? reportingManager,
    String? baseLocation,
    String? joiningDate,
    String? profilePhotoUrl,
    bool clearProfilePhoto = false,
    bool? active,
  }) => EmployeeProfile(
        id: id ?? this.id,
        employeeCode: employeeCode ?? this.employeeCode,
        fullName: fullName ?? this.fullName,
        mobile: mobile ?? this.mobile,
        email: email ?? this.email,
        department: department ?? this.department,
        designation: designation ?? this.designation,
        staffRole: staffRole ?? this.staffRole,
        staffRoleLabel: staffRoleLabel ?? this.staffRoleLabel,
        reportingManager: reportingManager ?? this.reportingManager,
        baseLocation: baseLocation ?? this.baseLocation,
        joiningDate: joiningDate ?? this.joiningDate,
        profilePhotoUrl: clearProfilePhoto
            ? null
            : (profilePhotoUrl ?? this.profilePhotoUrl),
        active: active ?? this.active,
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'employee_code': employeeCode,
        'full_name': fullName,
        'mobile': mobile,
        'email': email,
        'department': department,
        'designation': designation,
        'staff_role': staffRole,
        'staff_role_label': staffRoleLabel,
        'reporting_manager': reportingManager,
        'base_location': baseLocation,
        'joining_date': joiningDate,
        'profile_photo_url': profilePhotoUrl,
        'active': active,
      };
}

class AuthSession {
  const AuthSession({
    required this.token,
    required this.user,
    required this.employee,
  });
  final String token;
  final AuthUser user;
  final EmployeeProfile employee;

  factory AuthSession.fromJson(Map<String, dynamic> json) {
    final token = _asString(json['token']);
    if (token.isEmpty) {
      throw const FormatException('Login response missing token.');
    }

    final userRaw = json['user'];
    if (userRaw is! Map) {
      throw const FormatException('Login response missing user.');
    }
    final userJson = Map<String, dynamic>.from(userRaw);
    if (json['permissions'] is List) {
      userJson['permissions'] = json['permissions'];
    }

    final user = AuthUser.fromJson(userJson);
    final employeeRaw = json['employee'];
    final fallbackName = _usablePersonName(user.name) ?? '';
    final employee = employeeRaw is Map
        ? EmployeeProfile.fromJson(Map<String, dynamic>.from(employeeRaw))
        : EmployeeProfile.empty(name: fallbackName);

    final session = AuthSession(
      token: token,
      user: user,
      employee: employee,
    );
    if ((user.profilePhotoUrl == null || user.profilePhotoUrl!.isEmpty) &&
        (employee.profilePhotoUrl ?? '').isNotEmpty) {
      return session.copyWith(
        user: user.copyWith(profilePhotoUrl: employee.profilePhotoUrl),
      );
    }
    return session;
  }

  Map<String, dynamic> toJson() => {
        'token': token,
        'user': user.toJson(),
        'employee': employee.toJson(),
      };

  AuthSession copyWith({AuthUser? user, EmployeeProfile? employee}) =>
      AuthSession(
        token: token,
        user: user ?? this.user,
        employee: employee ?? this.employee,
      );

  /// Current profile photo for any login role.
  String? get profilePhotoUrl {
    final employeeUrl = employee.profilePhotoUrl?.trim();
    if (employeeUrl != null && employeeUrl.isNotEmpty) return employeeUrl;
    final userUrl = user.profilePhotoUrl?.trim();
    if (userUrl != null && userUrl.isNotEmpty) return userUrl;
    return null;
  }

  AuthSession applyProfilePhoto({
    AuthUser? user,
    EmployeeProfile? employee,
    String? profilePhotoUrl,
  }) {
    final nextUser = (user ?? this.user).copyWith(
      profilePhotoUrl: profilePhotoUrl,
      clearProfilePhoto: profilePhotoUrl == null || profilePhotoUrl.isEmpty,
    );
    final nextEmployee = (employee ?? this.employee).copyWith(
      profilePhotoUrl: profilePhotoUrl,
      clearProfilePhoto: profilePhotoUrl == null || profilePhotoUrl.isEmpty,
    );
    return copyWith(user: nextUser, employee: nextEmployee);
  }

  /// Person name for welcome UI. Never email or login ID.
  String get displayName {
    return _usablePersonName(user.name, loginId: user.loginId) ??
        _usablePersonName(employee.fullName, loginId: user.loginId) ??
        '';
  }
}

int _asInt(Object? value, {int fallback = 0}) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  return int.tryParse('$value') ?? fallback;
}

String _asString(Object? value, {String fallback = ''}) {
  if (value == null) return fallback;
  final text = '$value'.trim();
  return text.isEmpty ? fallback : text;
}

String? _asNullableString(Object? value) {
  if (value == null) return null;
  final text = '$value'.trim();
  return text.isEmpty ? null : text;
}

String? _usablePersonName(String? value, {String loginId = ''}) {
  final name = value?.trim() ?? '';
  if (name.isEmpty) return null;
  if (name.contains('@')) return null;
  if (loginId.trim().isNotEmpty &&
      name.toLowerCase() == loginId.trim().toLowerCase()) {
    return null;
  }
  return name;
}
