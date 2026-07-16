import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:transitx_mobile/core/api/api_exception.dart';
import 'package:transitx_mobile/core/l10n/app_strings.dart';
import 'package:transitx_mobile/features/auth/bloc/auth_bloc.dart';
import 'package:transitx_mobile/features/auth/data/auth_repository.dart';
import 'package:transitx_mobile/features/auth/models/auth_user.dart';
import 'package:transitx_mobile/features/auth/ui/login_screen.dart';

class MockAuthRepository extends Mock implements AuthRepository {}

void main() {
  late MockAuthRepository repository;
  late AuthBloc authBloc;

  setUp(() {
    repository = MockAuthRepository();
    authBloc = AuthBloc(repository: repository);
  });

  tearDown(() => authBloc.close());

  Widget wrap(Widget child) => MaterialApp(
        supportedLocales: AppStrings.supportedLocales,
        localizationsDelegates: const [
          AppStringsDelegate(),
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
          GlobalCupertinoLocalizations.delegate,
        ],
        home: BlocProvider<AuthBloc>.value(value: authBloc, child: child),
      );

  testWidgets('submits credentials through the AuthBloc', (tester) async {
    when(() => repository.login(
          email: 'jane@example.com',
          password: 'password123',
        )).thenAnswer((_) async => const AuthUser(
          id: 'u-1',
          name: 'Jane',
          email: 'jane@example.com',
        ));

    await tester.pumpWidget(wrap(const LoginScreen()));

    await tester.enterText(
        find.byType(TextFormField).first, 'jane@example.com');
    await tester.enterText(find.byType(TextFormField).last, 'password123');
    await tester.tap(find.byType(FilledButton));
    await tester.pumpAndSettle();

    verify(() => repository.login(
          email: 'jane@example.com',
          password: 'password123',
        )).called(1);
    expect(authBloc.state.status, AuthStatus.authenticated);
    expect(authBloc.state.user!.name, 'Jane');
  });

  testWidgets('shows the API error when login fails', (tester) async {
    when(() => repository.login(
          email: any(named: 'email'),
          password: any(named: 'password'),
        )).thenThrow(
        const ApiException('Invalid credentials', statusCode: 401));

    await tester.pumpWidget(wrap(const LoginScreen()));

    await tester.enterText(
        find.byType(TextFormField).first, 'jane@example.com');
    await tester.enterText(find.byType(TextFormField).last, 'wrongpassword');
    await tester.tap(find.byType(FilledButton));
    await tester.pumpAndSettle();

    expect(find.text('Invalid credentials'), findsOneWidget);
    expect(authBloc.state.status, AuthStatus.unauthenticated);
  });

  testWidgets('renders Arabic strings under an RTL locale', (tester) async {
    await tester.pumpWidget(MaterialApp(
      locale: const Locale('ar'),
      supportedLocales: AppStrings.supportedLocales,
      localizationsDelegates: const [
        AppStringsDelegate(),
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      home: BlocProvider<AuthBloc>.value(
        value: authBloc,
        child: const LoginScreen(),
      ),
    ));

    expect(find.text('تسجيل الدخول'), findsOneWidget);
    expect(
      Directionality.of(tester.element(find.text('تسجيل الدخول'))),
      TextDirection.rtl,
    );
  });
}
