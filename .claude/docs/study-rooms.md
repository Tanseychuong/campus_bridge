# Study Rooms

Study Rooms let signed-in students meet online to study together or attend a class. Open them from
**Study rooms** in the main menu.

## Two kinds of room

- **Focus room:** students study together to a shared Pomodoro timer (25/5, 50/10 or 90/15 minutes).
  Chat and microphones only work during breaks, so everyone stays focused.
- **Class:** one host teaches at a scheduled time. Students can chat at any time, but can only talk
  when the host allows them.

## Main features

- **Public or private:** public rooms are listed for everyone; private rooms need a 6-character invite code.
- **Video and sound:** up to 6 cameras per room, connected directly between browsers (WebRTC).
- **See who's studying:** a live member list showing what each person is working on.
- **Chat:** text chat inside the room.
- **Host controls:** start or stop the timer, open a class early, let students talk, and close the room.

## Where the code is

- Frontend: `frontend/src/study-rooms/`
- Backend: `backend/src/study-rooms/`
- Tests: `backend/tests/Unit/StudyRoomTimerTest.php`, `backend/tests/Feature/StudyRoomsTest.php`
