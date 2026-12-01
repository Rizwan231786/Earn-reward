final _email = RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$');

String? validateEmail(String? v) {
  if (v == null || v.trim().isEmpty) return 'Enter your email';
  if (!_email.hasMatch(v.trim())) return 'Enter a valid email address';
  return null;
}

/// Mirrors the backend rule: >= 10 chars and 3 of 4 character classes.
String? validateNewPassword(String? v) {
  if (v == null || v.length < 10) return 'Use at least 10 characters';
  final classes = [RegExp(r'[a-z]'), RegExp(r'[A-Z]'), RegExp(r'\d'), RegExp(r'[^A-Za-z0-9]')]
      .where((r) => r.hasMatch(v))
      .length;
  if (classes < 3) return 'Mix upper & lower case, numbers and symbols';
  return null;
}
