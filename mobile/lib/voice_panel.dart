import 'dart:async';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:path_provider/path_provider.dart';
import 'package:record/record.dart';

import 'api.dart';
import 'models.dart';

/// Голосовое родственнику после заявки: до 30 секунд, одно на заявку.
/// Приходит родственнику в Сойлефон, в контакт «DoSmart».
class VoicePanel extends StatefulWidget {
  final ShopApi api;
  final ShopSubmission order;
  final VoidCallback onActivity;
  const VoicePanel({
    super.key,
    required this.api,
    required this.order,
    required this.onActivity,
  });

  static const maxSeconds = 30;

  @override
  State<VoicePanel> createState() => _VoicePanelState();
}

enum _Step { idle, recording, recorded, sending, done }

class _VoicePanelState extends State<VoicePanel> {
  static const ink = Color(0xFF123F75);
  final recorder = AudioRecorder();
  _Step step = _Step.idle;
  Timer? ticker;
  int seconds = 0;
  String? path;
  String? error;
  String? result;

  Future<void> start() async {
    widget.onActivity();
    setState(() => error = null);
    try {
      if (!await recorder.hasPermission()) {
        setState(
          () => error = 'Нет доступа к микрофону. Обратитесь к сотруднику.',
        );
        return;
      }
      final dir = await getTemporaryDirectory();
      final file =
          '${dir.path}/voice-${DateTime.now().millisecondsSinceEpoch}.m4a';
      await recorder.start(
        const RecordConfig(
          encoder: AudioEncoder.aacLc,
          sampleRate: 16000,
          bitRate: 32000,
          numChannels: 1,
        ),
        path: file,
      );
      path = file;
      seconds = 0;
      setState(() => step = _Step.recording);
      ticker = Timer.periodic(const Duration(seconds: 1), (_) {
        widget.onActivity();
        setState(() => seconds++);
        if (seconds >= VoicePanel.maxSeconds) stop();
      });
    } catch (_) {
      setState(() {
        step = _Step.idle;
        error = 'Не удалось включить запись. Попробуйте ещё раз.';
      });
    }
  }

  Future<void> stop() async {
    ticker?.cancel();
    ticker = null;
    try {
      path = await recorder.stop() ?? path;
    } catch (_) {}
    if (!mounted) return;
    setState(() {
      if (seconds < 1) {
        step = _Step.idle;
        error = 'Запись слишком короткая. Нажмите и говорите.';
      } else {
        step = _Step.recorded;
      }
    });
  }

  Future<void> send() async {
    final file = path;
    if (file == null) return;
    widget.onActivity();
    setState(() {
      step = _Step.sending;
      error = null;
    });
    try {
      final bytes = await File(file).readAsBytes();
      final message = await widget.api.sendVoice(
        widget.order,
        bytes,
        seconds.clamp(1, VoicePanel.maxSeconds),
      );
      _deleteFile();
      if (!mounted) return;
      setState(() {
        result = message;
        step = _Step.done;
      });
    } on ShopException catch (e) {
      if (!mounted) return;
      // 409 — уже отправлено, 410 — время вышло: повторять бессмысленно.
      final final_ = e.status == 409 || e.status == 410 || e.status == 404;
      setState(() {
        error = e.message;
        step = final_ ? _Step.done : _Step.recorded;
        if (final_) result = e.message;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        error = 'Не удалось отправить. Попробуйте ещё раз.';
        step = _Step.recorded;
      });
    }
  }

  void again() {
    _deleteFile();
    setState(() {
      step = _Step.idle;
      seconds = 0;
      error = null;
    });
  }

  void _deleteFile() {
    final file = path;
    path = null;
    if (file != null) {
      File(file).delete().catchError((_) => File(file));
    }
  }

  @override
  void dispose() {
    ticker?.cancel();
    recorder.dispose();
    _deleteFile();
    super.dispose();
  }

  Widget label(String value, {double size = 18, bool bold = false}) => Text(
    value,
    textAlign: TextAlign.center,
    style: TextStyle(
      color: ink,
      fontSize: size,
      fontWeight: bold ? FontWeight.w600 : FontWeight.normal,
      height: 1.4,
    ),
  );

  @override
  Widget build(BuildContext context) {
    if (widget.order.voiceToken == null ||
        widget.order.rawOrderNumber == null) {
      return const SizedBox.shrink();
    }
    final left = VoicePanel.maxSeconds - seconds;
    final children = <Widget>[
      label('Голосовое родственнику', size: 22, bold: true),
      const SizedBox(height: 6),
      label(
        'До ${VoicePanel.maxSeconds} секунд. Например: «Оплати, пожалуйста, заказ». '
        'Придёт родственнику в приложение Сойлефон.',
        size: 16,
      ),
      const SizedBox(height: 14),
    ];
    switch (step) {
      case _Step.idle:
        children.add(
          FilledButton.icon(
            onPressed: start,
            icon: const Icon(Icons.mic, size: 28),
            label: const Text('Записать голосовое'),
          ),
        );
      case _Step.recording:
        children.addAll([
          label('Идёт запись… осталось $left с', size: 24, bold: true),
          const SizedBox(height: 8),
          LinearProgressIndicator(value: seconds / VoicePanel.maxSeconds),
          const SizedBox(height: 12),
          FilledButton.icon(
            onPressed: stop,
            icon: const Icon(Icons.stop, size: 28),
            label: const Text('Остановить'),
          ),
        ]);
      case _Step.recorded:
        children.addAll([
          label('Записано: $seconds с', size: 20, bold: true),
          const SizedBox(height: 12),
          Wrap(
            spacing: 12,
            runSpacing: 12,
            alignment: WrapAlignment.center,
            children: [
              FilledButton.icon(
                onPressed: send,
                icon: const Icon(Icons.send),
                label: const Text('Отправить'),
              ),
              OutlinedButton.icon(
                onPressed: again,
                icon: const Icon(Icons.refresh),
                label: const Text('Записать заново'),
              ),
            ],
          ),
        ]);
      case _Step.sending:
        children.addAll([
          const CircularProgressIndicator(),
          const SizedBox(height: 8),
          label('Отправляем…'),
        ]);
      case _Step.done:
        children.add(label(result ?? '', size: 20, bold: true));
    }
    if (error != null && step != _Step.done) {
      children.addAll([
        const SizedBox(height: 10),
        Text(
          error!,
          textAlign: TextAlign.center,
          style: const TextStyle(color: Color(0xFFB3261E), fontSize: 16),
        ),
      ]);
    }
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        border: Border.all(color: ink.withValues(alpha: 0.25), width: 1.5),
        borderRadius: BorderRadius.circular(14),
      ),
      child: Column(mainAxisSize: MainAxisSize.min, children: children),
    );
  }
}
