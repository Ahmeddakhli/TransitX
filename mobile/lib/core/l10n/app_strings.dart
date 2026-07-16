import 'package:flutter/widgets.dart';

/// Lightweight en/ar string table. The app ships Arabic-first (RTL) with an
/// English fallback; Material/Cupertino widget strings come from
/// `flutter_localizations` delegates registered in the app widget.
class AppStrings {
  AppStrings(this.locale);

  final Locale locale;

  static AppStrings of(BuildContext context) =>
      Localizations.of<AppStrings>(context, AppStrings) ??
      AppStrings(const Locale('en'));

  static const supportedLocales = [Locale('en'), Locale('ar')];

  static const _en = <String, String>{
    'app_title': 'TransitX',
    'login': 'Log in',
    'register': 'Create account',
    'email': 'Email',
    'password': 'Password',
    'name': 'Full name',
    'phone': 'Phone',
    'search_trips': 'Search trips',
    'origin': 'From',
    'destination': 'To',
    'date': 'Date',
    'no_trips': 'No trips found for this day.',
    'select_seat': 'Select a seat',
    'book_now': 'Book now',
    'my_bookings': 'My bookings',
    'wallet': 'Wallet',
    'balance': 'Balance',
    'top_up': 'Top up',
    'transactions': 'Transactions',
    'coupon_code': 'Coupon code',
    'apply': 'Apply',
    'assistant': 'Assistant',
    'notifications': 'Notifications',
    'my_trips': 'My trips',
    'manifest': 'Manifest',
    'scan_to_board': 'Scan to board',
    'update_status': 'Update status',
    'logout': 'Log out',
  };

  static const _ar = <String, String>{
    'app_title': 'ترانزيت إكس',
    'login': 'تسجيل الدخول',
    'register': 'إنشاء حساب',
    'email': 'البريد الإلكتروني',
    'password': 'كلمة المرور',
    'name': 'الاسم الكامل',
    'phone': 'رقم الهاتف',
    'search_trips': 'ابحث عن رحلات',
    'origin': 'من',
    'destination': 'إلى',
    'date': 'التاريخ',
    'no_trips': 'لا توجد رحلات في هذا اليوم.',
    'select_seat': 'اختر مقعدًا',
    'book_now': 'احجز الآن',
    'my_bookings': 'حجوزاتي',
    'wallet': 'المحفظة',
    'balance': 'الرصيد',
    'top_up': 'شحن الرصيد',
    'transactions': 'العمليات',
    'coupon_code': 'كود الخصم',
    'apply': 'تطبيق',
    'assistant': 'المساعد',
    'notifications': 'الإشعارات',
    'my_trips': 'رحلاتي',
    'manifest': 'كشف الركاب',
    'scan_to_board': 'امسح للصعود',
    'update_status': 'تحديث الحالة',
    'logout': 'تسجيل الخروج',
  };

  String get(String key) =>
      (locale.languageCode == 'ar' ? _ar[key] : _en[key]) ?? _en[key] ?? key;
}

class AppStringsDelegate extends LocalizationsDelegate<AppStrings> {
  const AppStringsDelegate();

  @override
  bool isSupported(Locale locale) =>
      AppStrings.supportedLocales.any(
        (l) => l.languageCode == locale.languageCode,
      );

  @override
  Future<AppStrings> load(Locale locale) async => AppStrings(locale);

  @override
  bool shouldReload(AppStringsDelegate old) => false;
}
